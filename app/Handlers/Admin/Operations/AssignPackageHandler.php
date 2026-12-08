<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\AssignPackageCommand;
use App\Commands\Admin\Operations\HistoricalBackfillCommand;
use App\Commands\Booking\CreateBookingCommand;
use App\Enums\BookingStatusEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\Booking;
use App\Models\Package;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HistoricalBackfillService;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Services\Validation\AssignPackageValidatorService;
use App\Services\Validation\HistoricalBackfillValidatorService;
use App\Support\Time\StudioTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final readonly class AssignPackageHandler
{
    private const LANG = 'dashboard.operations_ui.historical_backfill.';
    private const IDEMPOTENCY_TTL = 300;

    public function __construct(
        private BookingService $bookingService,
        private PricingService $pricingService,
        private AssignPackageValidatorService $validator,
        private HistoricalBackfillValidatorService $backfillValidator,
        private HistoricalBackfillService $backfillService,
        private PurchasePaymentService $purchasePayments,
    ) {}

    public function handle(AssignPackageCommand $command): Booking
    {
        $user = User::findOrFail($command->userId);

        $this->assertAccountAcceptsAPackage($user);

        if ($command->purchasedAt === null) {
            return $this->assignLive($user, $command);
        }

        return $this->recordHistorical($user, $command);
    }

    private function assertAccountAcceptsAPackage(User $user): void
    {
        if ($user->isFrozen()) {
            throw ValidationException::withMessages([
                'user_id' => __('dashboard.operations_ui.errors.frozen_account'),
            ]);
        }

        if ($user->bookings()->where('status', BookingStatusEnum::FROZEN)->exists()) {
            throw ValidationException::withMessages([
                'user_id' => __('dashboard.operations_ui.errors.unfreeze_first'),
            ]);
        }
    }

    private function assignLive(User $user, AssignPackageCommand $command): Booking
    {
        if ($command->purchaseKey !== null) {
            $existing = Booking::query()->where('purchase_idempotency_key', $command->purchaseKey)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $package = Package::findOrFail($command->packageId);
        $expiresAt = $package->validity_days ? StudioTime::validUntil($package->validity_days) : null;
        $actor = $this->actor($command);
        $split = (bool) config('payments.split_enabled');

        if ($command->payments !== null && ! $split) {
            throw new FinancialRuleException(
                FinancialRuleException::LINES_NOT_ALLOWED,
                'Split payments are not enabled.',
            );
        }

        $resolvedCurrencyId = $command->currencyId ?? $this->pricingService->getBaseCurrencyId();

        if (! $split) {
            return $this->assignLegacySingleCurrency($user, $command, $package, $expiresAt, $resolvedCurrencyId, $actor);
        }

        $basePrice = $this->pricingService->getBasePrice($package);

        if ($basePrice === null) {
            throw ValidationException::withMessages(['package_id' => 'This package has no base price configured.']);
        }

        return $this->bookingService->createFromPackage(new CreateBookingCommand(
            user: $user,
            package: $package,
            expiresAt: $expiresAt,
            createdBy: $command->createdBy,
            afterCreate: function (Booking $booking) use ($command, $basePrice, $actor, $resolvedCurrencyId): void {
                if ($command->payments !== null) {
                    $this->purchasePayments->record(
                        $booking,
                        PaymentEntry::TYPE_BOOKING,
                        $basePrice,
                        $command->payments,
                        $actor,
                        $booking->purchased_at,
                        $command->ratesToken,
                        $command->purchaseKey,
                    );

                    return;
                }

                $this->purchasePayments->recordSingleCurrency(
                    $booking,
                    PaymentEntry::TYPE_BOOKING,
                    $basePrice,
                    $resolvedCurrencyId,
                    $actor,
                    $booking->purchased_at,
                    $command->purchaseKey,
                );
            },
        ));
    }

    /**
     * Feature flag off: the legacy single-currency behaviour is unchanged. The payment is still
     * written to the ledger (one line) so every report can read the ledger.
     */
    private function assignLegacySingleCurrency(
        User $user,
        AssignPackageCommand $command,
        Package $package,
        mixed $expiresAt,
        int $currencyId,
        User $actor,
    ): Booking {
        $paidAmount = $this->validator->validateAndComputeAmount(
            $command->packageId,
            $currencyId,
            $command->clientSentAmount,
        );

        $exchangeRateSnapshot = $this->pricingService->getExchangeRateForSnapshot($currencyId);
        $basePrice = (int) $this->pricingService->getBasePrice($package);

        return $this->bookingService->createFromPackage(new CreateBookingCommand(
            user: $user,
            package: $package,
            expiresAt: $expiresAt,
            currencyId: $currencyId,
            paidAmount: $paidAmount,
            exchangeRateSnapshot: $exchangeRateSnapshot,
            createdBy: $command->createdBy,
            afterCreate: fn (Booking $booking) => $this->purchasePayments->recordUnvalidatedSingleLine(
                $booking,
                PaymentEntry::TYPE_BOOKING,
                $basePrice,
                $currencyId,
                $paidAmount,
                $actor,
                $booking->purchased_at,
                $command->purchaseKey,
            ),
        ));
    }

    private function actor(AssignPackageCommand $command): User
    {
        return User::findOrFail($command->createdBy);
    }

    private function recordHistorical(User $user, AssignPackageCommand $command): Booking
    {
        $idempotencyKey = (string) $command->idempotencyKey;

        $this->acquireIdempotencyKey($idempotencyKey);

        try {
            $plan = $this->backfillValidator->validate($user, new HistoricalBackfillCommand(
                userId: $command->userId,
                packageId: $command->packageId,
                purchasedAt: Carbon::parse($command->purchasedAt)->startOfDay(),
                currencyId: $command->currencyId,
                paidAmount: $command->clientSentAmount,
                attendedSessionIds: $command->attendedSessionIds,
                missedSessionIds: $command->missedSessionIds,
                exchangeRateOverride: $command->exchangeRateOverride,
            ));

            return $this->backfillService->backfill($plan, $command->createdBy);
        } catch (\Throwable $e) {
            Cache::forget($this->cacheKey($idempotencyKey));
            throw $e;
        }
    }

    private function acquireIdempotencyKey(string $key): void
    {
        if (Cache::add($this->cacheKey($key), true, self::IDEMPOTENCY_TTL)) {
            return;
        }

        throw ValidationException::withMessages([
            'idempotency_key' => __(self::LANG . 'error_duplicate_submission'),
        ]);
    }

    private function cacheKey(string $key): string
    {
        return "backfill:{$key}";
    }
}
