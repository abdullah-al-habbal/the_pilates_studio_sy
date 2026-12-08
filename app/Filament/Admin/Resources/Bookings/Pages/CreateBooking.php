<?php

namespace App\Filament\Admin\Resources\Bookings\Pages;

use App\Commands\Booking\CreateBookingCommand;
use App\DTOs\Finance\PaymentLineDTO;
use App\Exceptions\FinancialRuleException;
use App\Filament\Admin\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\Package;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Support\Time\StudioTime;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBooking extends CreateRecord
{
    protected static string $resource = BookingResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }

    /**
     * With split payments enabled the booking and its payment lines are recorded together, in one
     * transaction, through the same engine as the operations modal. A payment that does not match the
     * base price exactly rolls everything back. With the feature off the legacy behaviour is unchanged.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $package = Package::findOrFail($data['package_id']);
        $user = User::findOrFail($data['user_id']);
        $pricing = app(PricingService::class);
        $basePrice = $pricing->getBasePrice($package);

        if ($basePrice === null) {
            $this->failPayment('This package has no base price configured.');
        }

        $actor = auth()->user();

        if (! config('payments.split_enabled')) {
            // Legacy single-currency path: still goes through the booking service and writes the
            // ledger line, so a booking made here is never invisible to revenue reports.
            $baseCurrencyId = app(CurrencyService::class)->getBaseCurrency()->id;

            return app(BookingService::class)->createFromPackage(new CreateBookingCommand(
                user: $user,
                package: $package,
                expiresAt: $package->validity_days ? StudioTime::validUntil($package->validity_days) : null,
                currencyId: $baseCurrencyId,
                paidAmount: $basePrice,
                exchangeRateSnapshot: app(PricingService::class)->getExchangeRateForSnapshot($baseCurrencyId),
                createdBy: auth()->id(),
                afterCreate: fn (Booking $booking) => app(PurchasePaymentService::class)->recordUnvalidatedSingleLine(
                    $booking,
                    PaymentEntry::TYPE_BOOKING,
                    $basePrice,
                    $baseCurrencyId,
                    $basePrice,
                    $actor,
                    $booking->purchased_at,
                ),
            ));
        }

        try {
            $payments = PaymentLineDTO::listFrom(array_values($data['payments'] ?? [])) ?? [];

            return app(BookingService::class)->createFromPackage(new CreateBookingCommand(
                user: $user,
                package: $package,
                expiresAt: $package->validity_days ? StudioTime::validUntil($package->validity_days) : null,
                createdBy: auth()->id(),
                afterCreate: fn (Booking $booking) => app(PurchasePaymentService::class)->record(
                    $booking,
                    PaymentEntry::TYPE_BOOKING,
                    $basePrice,
                    $payments,
                    $actor,
                    $booking->purchased_at,
                ),
            ));
        } catch (FinancialRuleException $e) {
            $this->failPayment($e->getMessage());
        }
    }

    private function failPayment(string $message): never
    {
        Notification::make()->title('Payment not recorded')->body($message)->danger()->send();

        $this->halt();
    }
}
