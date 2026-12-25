<?php

// app/Listeners/CreateInitialBookingForUserSuccessfullyRegisteredListener.php

declare(strict_types=1);

namespace App\Listeners;

use App\Commands\Booking\CreateBookingCommand;
use App\Events\UserSuccessfullyRegisteredEvent;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Services\Package\PackageService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class CreateInitialBookingForUserSuccessfullyRegisteredListener implements ShouldQueue
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly PackageService $packageService,
        private readonly PurchasePaymentService $payments,
    ) {}

    public function handle(UserSuccessfullyRegisteredEvent $event): void
    {
        $user = $event->user;

        if ($this->bookingService->userHasActiveCreditBooking($user)) {
            Log::info('User already has active booking', ['user_id' => $user->id]);

            return;
        }

        $package = $this->packageService->getCheapestActivePackage();

        if (! $package) {
            Log::error('No active package found for auto-booking', ['user_id' => $user->id]);

            return;
        }

        $this->bookingService->createFromPackage(new CreateBookingCommand(
            user: $user,
            package: $package,
            expiresAt: Carbon::now()->addDays(10),
            afterCreate: fn (Booking $booking) => $this->payments->markFree($booking),
        ));
    }
}
