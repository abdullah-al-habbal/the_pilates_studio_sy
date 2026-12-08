<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Enums\BookingSourceTypeEnum;
use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\BookingSession\BookingSessionEloquentRepository;
use App\Support\Time\StudioTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingFreezeService
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly BookingEloquentRepository $bookingRepository,
        private readonly BookingSessionEloquentRepository $bookingSessionRepository,
    ) {}

    /**
     * Freeze an active booking.
     * Marks the booking as FROZEN, records frozen_at.
     */
    public function freeze(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $booking = $this->lockFresh($booking);

            if ($booking->status !== BookingStatusEnum::ACTIVE) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Only active bookings can be frozen.',
                ]);
            }

            if ($booking->remaining_credits <= 0) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Cannot freeze a package with no remaining credits. Assign a new package first.',
                ]);
            }

            // Freezing pauses the validity clock; an already-expired package has none left to pause.
            if ($booking->isExpired()) {
                throw ValidationException::withMessages([
                    'booking_id' => 'This package has already expired and cannot be frozen.',
                ]);
            }

            $booking->update([
                'status' => BookingStatusEnum::FROZEN,
                'frozen_at' => now(),
                'source_type' => BookingSourceTypeEnum::FREEZE_ORIGIN,
            ]);
        });
    }

    /**
     * Unfreeze a booking.
     * Calculates remaining validity days, creates a new FREEZE_RESUME booking,
     * leaves the original as historical record.
     */
    public function unfreeze(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking): Booking {
            $booking = $this->lockFresh($booking);

            if ($booking->status !== BookingStatusEnum::FROZEN) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Booking is not currently frozen.',
                ]);
            }

            // Freezing pauses validity: the studio days that were left on the day it was frozen are
            // what the resumed package gets, counted from today and ending at the end of that
            // studio day (the same rule packages get when assigned). Whole studio days both ways, so
            // repeated freeze cycles never drift. Legacy rows without frozen_at count from today.
            $originalExpiry = $booking->expires_at;

            if ($originalExpiry === null) {
                $newExpiry = null;
            } else {
                $tz = StudioTime::timezone();
                $pausedDay = ($booking->frozen_at ?? now())->copy()->setTimezone($tz)->startOfDay();
                $remainingDays = (int) $pausedDay->diffInDays($originalExpiry->copy()->setTimezone($tz)->startOfDay(), false);

                if ($remainingDays < 0) {
                    throw ValidationException::withMessages([
                        'booking_id' => 'The original package validity had fully elapsed before it was frozen. No resumption is possible.',
                    ]);
                }

                $newExpiry = StudioTime::validUntil($remainingDays);
            }

            $remainingCredits = $booking->remaining_credits;

            // The replacement below is always active with credits, so it always contends for
            // unique_active_booking_per_user. Without this check the insert raised a raw 1062 and
            // UnfreezeBookingAction handed the SQL string straight to the admin.
            $this->bookingRepository->expireStaleActiveBookings($booking->user_id);

            $blocking = $this->bookingRepository->findBlockingActiveBooking($booking->user_id, lock: true);

            if ($blocking !== null) {
                throw ValidationException::withMessages([
                    'booking_id' => __('dashboard.operations_ui.errors.active_booking_exists', [
                        'package_name' => $blocking->package?->name ?? '—',
                        'remaining_credits' => $blocking->remaining_credits,
                    ]),
                ]);
            }

            // Reserved sessions hold spent credits and move to the resumed booking (below), so those
            // credits move with them: released here, part of the resumed total there. Without this
            // a later cancellation finds remaining == total and restores nothing.
            $reservedCount = $this->bookingSessionRepository->countReservedForBooking($booking->id);

            $booking->update([
                'unfrozen_at' => now(),
                'status' => BookingStatusEnum::CANCELLED,
                'released_credits' => $booking->released_credits + $remainingCredits + $reservedCount,
                'remaining_credits' => 0,
            ]);

            $resumed = Booking::create([
                'validity_days_snapshot' => $booking->validity_days_snapshot,
                'user_id' => $booking->user_id,
                'created_by' => $booking->created_by,
                'purchased_at' => $booking->purchased_at,
                'package_id' => $booking->package_id,
                'total_credits' => $remainingCredits + $reservedCount,
                'remaining_credits' => $remainingCredits,
                'status' => BookingStatusEnum::ACTIVE,
                'expires_at' => $newExpiry,
                'source_type' => BookingSourceTypeEnum::FREEZE_RESUME,
                'parent_booking_id' => $booking->id,
            ]);

            // Payment snapshots travel with the package. The money itself stays in the ledger on the
            // root booking (Booking::paymentChainIds); copying these display/summary fields creates no
            // ledger line, so revenue is never counted twice. The idempotency key stays on the root.
            $resumed->forceFill([
                'paid_amount' => $booking->paid_amount,
                'currency_id' => $booking->currency_id,
                'exchange_rate_snapshot' => $booking->exchange_rate_snapshot,
                'price_base_amount' => $booking->price_base_amount,
                'payment_origin' => $booking->payment_origin,
            ])->save();

            // Reserved sessions hold credits. The old booking is now CANCELLED, and cancelling a
            // session on a CANCELLED booking restores nothing, so they must follow the credits.
            $this->bookingSessionRepository->moveReservedToBooking($booking->id, $resumed->id);

            return $resumed;
        });
    }

    private function lockFresh(Booking $booking): Booking
    {
        return $this->bookingRepository->find($booking->id, lockForUpdate: true) ?? $booking;
    }
}
