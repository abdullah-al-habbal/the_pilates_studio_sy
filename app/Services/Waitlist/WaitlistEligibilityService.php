<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Models\Booking;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Support\Collection;

/**
 * Whether a client could take a seat right now. Uses the same booking the mobile reserve path
 * spends from (User::activeCreditBooking: ACTIVE, credits left, not expired). FROZEN and
 * PENDING_PAYMENT packages hold no spendable credit, so they never qualify.
 *
 * User::can_reserve_class is deliberately not used: total_remaining_credits also counts ACTIVE
 * bookings that have already expired.
 */
final readonly class WaitlistEligibilityService
{
    public function activeBookingFor(User $user): ?Booking
    {
        $booking = $user->activeCreditBooking()->first();

        return $booking !== null && ! $booking->isExpired() && $booking->remaining_credits > 0
            ? $booking
            : null;
    }

    public function canTakeSeat(User $user): bool
    {
        return ! $user->trashed()
            && $user->isActive()
            && $this->activeBookingFor($user) !== null;
    }

    /**
     * @param  Collection<int, WaitlistEntry>  $entries  with `user` loaded
     */
    public function countEligible(Collection $entries): int
    {
        return $entries->filter(fn (WaitlistEntry $entry): bool => $entry->user !== null && $this->canTakeSeat($entry->user))->count();
    }
}
