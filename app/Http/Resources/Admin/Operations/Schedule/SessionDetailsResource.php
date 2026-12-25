<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations\Schedule;

use App\Models\BookingSession;
use Illuminate\Http\Request;

/** A class of the day with who holds a seat in it. */
final class SessionDetailsResource extends DailySessionResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'takes_place' => $this->isScheduled() && $this->class?->trashed() === false && $this->class->isActive(),
            // A walk-in added now is marked as attended at once.
            'check_in_open' => $this->isCheckInOpen(),
            'seats' => $this->bookingSessions->map(fn (BookingSession $seat): array => [
                'id' => $seat->id,
                // Null until somebody records it: the stored default would read as an absence.
                'attendance' => $seat->hasRecordedAttendance() ? $seat->attendance_status?->value : null,
                'name' => $seat->booking?->user?->fullname,
                'phone' => $seat->booking?->user?->phone_number,
                'credits' => (int) $seat->booking?->user?->credits,
            ])->values(),
        ];
    }
}
