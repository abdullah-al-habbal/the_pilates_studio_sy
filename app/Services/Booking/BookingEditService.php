<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use App\Models\Refund;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Services\Log\LoggingService;
use App\Support\Time\StudioTime;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Direct edit of an assigned package. Only the dates are editable: money, the exchange-rate
 * snapshot, the credit total and the package itself stay as they were recorded.
 *
 * The two dates are studio calendar days. A day that was not changed keeps its stored instant, so
 * editing the expiry never moves the sale to another day or month.
 */
final readonly class BookingEditService
{
    public function __construct(
        private BookingService $bookings,
        private BookingEloquentRepository $repository,
        private LoggingService $logger,
    ) {}

    public function updateDates(
        int $bookingId,
        CarbonInterface $purchasedAt,
        ?CarbonInterface $expiresAt,
        int $adminId,
    ): Booking {
        return DB::transaction(function () use ($bookingId, $purchasedAt, $expiresAt, $adminId): Booking {
            $booking = $this->bookings->find($bookingId, true);

            $this->assertEditable($booking);
            $this->assertDatesAreSane($purchasedAt, $expiresAt);

            $day = fn (?CarbonInterface $instant): ?string => $instant === null ? null : StudioTime::local($instant)->toDateString();
            $before = [
                'purchased_at' => $day($booking->purchased_at),
                'expires_at' => $day($booking->expires_at),
                'status' => $booking->status->value,
            ];

            if ($before['purchased_at'] !== $purchasedAt->toDateString()) {
                $booking->purchased_at = StudioTime::parse($purchasedAt->toDateString() . ' 00:00:00');
            }

            if ($before['expires_at'] !== $expiresAt?->toDateString()) {
                $booking->expires_at = $expiresAt === null ? null : StudioTime::parse($expiresAt->toDateString() . ' 23:59:59');
            }

            $booking->save();

            $this->reconcileStatus($booking);

            $this->logger->info('Booking dates edited by admin', [
                'booking_id' => $booking->id,
                'admin_id' => $adminId,
                'before' => $before,
                'after' => [
                    'purchased_at' => $day($booking->purchased_at),
                    'expires_at' => $day($booking->expires_at),
                    'status' => $booking->status->value,
                ],
            ]);

            return $booking;
        });
    }

    private function assertEditable(Booking $booking): void
    {
        if (in_array($booking->status, [BookingStatusEnum::CANCELLED, BookingStatusEnum::FROZEN, BookingStatusEnum::PENDING_PAYMENT], true)
            || Refund::query()->where('refundable_type', Booking::class)->where('refundable_id', $booking->id)->exists()) {
            throw ValidationException::withMessages([
                'booking_id' => 'A pending, cancelled, frozen or refunded package cannot be edited.',
            ]);
        }
    }

    private function assertDatesAreSane(CarbonInterface $purchasedAt, ?CarbonInterface $expiresAt): void
    {
        if ($purchasedAt->toDateString() > StudioTime::now()->toDateString()) {
            throw ValidationException::withMessages([
                'purchased_at' => 'The purchase date cannot be in the future.',
            ]);
        }

        if ($expiresAt !== null && $expiresAt->toDateString() < $purchasedAt->toDateString()) {
            throw ValidationException::withMessages([
                'expires_at' => 'The expiry date cannot be before the purchase date.',
            ]);
        }
    }

    /**
     * No credits left → EXHAUSTED; past expiry → EXPIRED; otherwise ACTIVE, which also has to
     * be allowed by the one-active-package-per-client rule.
     */
    private function reconcileStatus(Booking $booking): void
    {
        $target = match (true) {
            $booking->remaining_credits <= 0 => BookingStatusEnum::EXHAUSTED,
            $booking->expires_at !== null && $booking->expires_at->isPast() => BookingStatusEnum::EXPIRED,
            default => BookingStatusEnum::ACTIVE,
        };

        if ($target === $booking->status) {
            return;
        }

        if ($target === BookingStatusEnum::ACTIVE) {
            $blocking = $this->repository->findBlockingActiveBooking($booking->user_id, lock: true);

            if ($blocking !== null && $blocking->id !== $booking->id) {
                throw ValidationException::withMessages([
                    'expires_at' => 'These dates would reactivate this package, but the client already has another active package.',
                ]);
            }
        }

        $this->repository->updateStatus($booking->id, $target);
        $booking->refresh();
    }
}
