<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Commands\Booking\CreateBookingCommand;
use App\Enums\BookingStatusEnum;
use App\Enums\Finance\PaymentOriginEnum;
use App\Models\Booking;
use App\Models\Package;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Services\Log\LoggingService;
use App\Support\Time\StudioTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Packages a customer buys through the mobile API. There is no payment gateway, so the app can only
 * ask for a package: the booking waits in PENDING_PAYMENT and holds no credits (all released) and no
 * ledger lines, therefore it is never revenue. Staff confirm it by recording the money through the
 * normal assign flow (AssignPackageHandler), which calls activate() inside the same transaction as
 * the ledger write. Cancelling or timing out a pending booking touches no financial record.
 */
final class PendingPurchaseService
{
    public function __construct(
        private readonly BookingEloquentRepository $bookings,
        private readonly BookingService $bookingService,
        private readonly PricingService $pricing,
        private readonly PurchasePaymentService $payments,
        private readonly LoggingService $logger,
    ) {}

    public function findPendingFor(User $user, bool $lock = false): ?Booking
    {
        return Booking::query()
            ->where('user_id', $user->id)
            ->where('status', BookingStatusEnum::PENDING_PAYMENT->value)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->latest('id')
            ->first();
    }

    /**
     * @throws ValidationException
     */
    public function request(User $user, Package $package, ?string $idempotencyKey = null): Booking
    {
        return DB::transaction(function () use ($user, $package, $idempotencyKey): Booking {
            if ($user->isFrozen() || $user->bookings()->where('status', BookingStatusEnum::FROZEN->value)->exists()) {
                throw ValidationException::withMessages([
                    'user_id' => __('dashboard.operations_ui.errors.unfreeze_first'),
                ]);
            }

            $this->bookings->expireStaleActiveBookings($user->id);
            $this->bookingService->assertNoActiveBooking($user, lock: true);

            $pending = $this->findPendingFor($user, lock: true);

            if ($pending !== null) {
                if ($pending->package_id === $package->id) {
                    return $pending; // same request again: nothing new to create
                }

                throw ValidationException::withMessages([
                    'package_id' => 'You already have a purchase waiting for payment confirmation. Ask the studio to confirm or cancel it first.',
                ]);
            }

            $basePrice = $this->pricing->getBasePrice($package);

            if ($basePrice === null) {
                throw ValidationException::withMessages(['package_id' => 'This package has no base price configured.']);
            }

            if ($basePrice === 0) {
                // Nothing to collect: a free package carries no money risk, so it activates at once
                // (as before) and is recorded as FREE with no ledger lines.
                return $this->bookingService->createFromPackage(new CreateBookingCommand(
                    user: $user,
                    package: $package,
                    expiresAt: $package->validity_days ? StudioTime::validUntil($package->validity_days) : null,
                    afterCreate: fn (Booking $created) => $this->payments->record(
                        $created,
                        PaymentEntry::TYPE_BOOKING,
                        0,
                        [],
                        $user,
                        $created->purchased_at,
                        idempotencyKey: $idempotencyKey,
                    ),
                ));
            }

            $booking = $this->bookings->create([
                'user_id' => $user->id,
                'created_by' => $user->id,
                'package_id' => $package->id,
                'total_credits' => $package->total_credits,
                'remaining_credits' => 0,
                'released_credits' => $package->total_credits,
                'status' => BookingStatusEnum::PENDING_PAYMENT->value,
                'expires_at' => null,
                'purchased_at' => now(),
            ]);

            // BookingObserver derives an expiry from purchased_at; validity only starts once paid.
            $booking->forceFill([
                'expires_at' => null,
                'payment_origin' => PaymentOriginEnum::PENDING->value,
                'price_base_amount' => $basePrice,
                'purchase_idempotency_key' => $idempotencyKey,
            ])->save();

            $this->logger->info('Pending purchase requested', ['booking_id' => $booking->id, 'user_id' => $user->id, 'package_id' => $package->id]);

            return $booking;
        });
    }

    /**
     * Turns a pending booking into an ACTIVE paid one. $afterCreate records the money (ledger lines,
     * PAID stamp) and may throw to reject it, which rolls everything back.
     *
     * @throws ValidationException
     */
    public function activate(Booking $pending, CreateBookingCommand $command): Booking
    {
        return DB::transaction(function () use ($pending, $command): Booking {
            $booking = $this->bookings->find($pending->id, lockForUpdate: true);

            if ($booking === null || $booking->status !== BookingStatusEnum::PENDING_PAYMENT) {
                throw ValidationException::withMessages(['booking_id' => 'This purchase is no longer waiting for payment.']);
            }

            $this->bookings->expireStaleActiveBookings($booking->user_id);
            $this->bookingService->assertNoActiveBooking($booking->user, lock: true);

            $clientKey = $booking->purchase_idempotency_key;

            $booking->forceFill([
                'status' => BookingStatusEnum::ACTIVE->value,
                'remaining_credits' => $booking->total_credits,
                'released_credits' => 0,
                'expires_at' => $command->expiresAt,
                'purchased_at' => now(),
                'created_by' => $command->createdBy ?? $booking->created_by,
                'currency_id' => $command->currencyId,
                'paid_amount' => $command->paidAmount,
                'exchange_rate_snapshot' => $command->exchangeRateSnapshot,
                'payment_confirmed_at' => now(),
                'payment_confirmed_by' => $command->createdBy,
            ])->save();

            if ($command->afterCreate !== null) {
                ($command->afterCreate)($booking);
            }

            // The recorder stamps the staff request key; keep the customer's own replay key.
            if ($clientKey !== null && $booking->purchase_idempotency_key === null) {
                $booking->forceFill(['purchase_idempotency_key' => $clientKey])->save();
            }

            $this->logger->info('Pending purchase confirmed', [
                'booking_id' => $booking->id,
                'confirmed_by' => $command->createdBy,
            ]);

            return $booking;
        });
    }

    public function cancel(Booking $booking, ?User $actor, string $reason): void
    {
        DB::transaction(function () use ($booking, $actor, $reason): void {
            $locked = $this->bookings->find($booking->id, lockForUpdate: true);

            if ($locked === null || $locked->status !== BookingStatusEnum::PENDING_PAYMENT) {
                throw ValidationException::withMessages(['booking_id' => 'This purchase is no longer waiting for payment.']);
            }

            // A pending purchase can never own money; refuse rather than hide a ledger anomaly.
            if (PaymentEntry::query()->where('payable_type', PaymentEntry::TYPE_BOOKING)->where('payable_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['booking_id' => 'This purchase already has payment lines; refund it instead.']);
            }

            $locked->forceFill(['status' => BookingStatusEnum::CANCELLED->value])->save();

            $this->logger->info('Pending purchase cancelled', [
                'booking_id' => $locked->id,
                'actor_id' => $actor?->id,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Pending purchases nobody confirmed within $hours are cancelled (no money was ever recorded).
     */
    public function cancelStale(int $hours): int
    {
        $cancelled = 0;

        Booking::query()
            ->where('status', BookingStatusEnum::PENDING_PAYMENT->value)
            ->where('purchased_at', '<', now()->subHours($hours))
            ->pluck('id')
            ->each(function (int $id) use (&$cancelled, $hours): void {
                try {
                    $this->cancel(Booking::query()->findOrFail($id), null, "not confirmed within {$hours}h");
                    $cancelled++;
                } catch (ValidationException) {
                    // confirmed or cancelled meanwhile
                }
            });

        return $cancelled;
    }
}
