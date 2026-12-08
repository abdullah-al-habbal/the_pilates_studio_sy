<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class BookingSessionPolicy
{
    use HandlesAuthorization;

    public function reserve(User $user, Booking $booking, ClassSession $classSession): bool
    {
        return $booking->user_id === $user->id
            && $booking->isActive()
            && $classSession->available_spots > 0;
    }

    /**
     * A reservation may be cancelled by the client who owns it or by an admin.
     * The 24h window is a separate rule (CancellationPolicyService), not an authorization concern.
     */
    public function cancel(User $user, BookingSession $bookingSession): bool
    {
        return $user->isAdmin()
            || $bookingSession->booking?->user_id === $user->id;
    }

    /**
     * Filament booking-session management: admins and main admins only. Customers use the mobile
     * API (reserve/cancel above), never the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, BookingSession $bookingSession): bool
    {
        return $user->isAdmin()
            || $bookingSession->booking?->user_id === $user->id;
    }

    /** "Create" means reserve through BookingSessionService (credit spent, capacity checked). */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Raw edits of a reservation row are never allowed; use swap/cancel/attendance. */
    public function update(User $user, BookingSession $bookingSession): bool
    {
        return false;
    }

    public function swap(User $user, BookingSession $bookingSession): bool
    {
        return $user->isAdmin();
    }

    public function markAttendance(User $user, BookingSession $bookingSession): bool
    {
        return $user->isAdmin();
    }

    /** Delete goes through BookingSessionService::deleteReservation, which restores the credit. */
    public function delete(User $user, BookingSession $bookingSession): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function restore(User $user, BookingSession $bookingSession): bool
    {
        return false;
    }

    public function forceDelete(User $user, BookingSession $bookingSession): bool
    {
        return false;
    }
}
