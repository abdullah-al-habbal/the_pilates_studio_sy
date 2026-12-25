<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations\Schedule;

use App\Models\ClassSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One class of the day. The dates and times are on the studio clock; the panel writes them in the reader's language.
 *
 * @mixin ClassSession
 */
class DailySessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $capacity = (int) $this->total_spots;
        $reserved = (int) $this->reserved_count;

        return [
            'id' => $this->id,
            'title' => $this->class?->title,
            'instructor' => $this->class?->instructor?->name,
            'date' => $this->date?->toDateString(),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'duration_minutes' => $this->duration_minutes,
            'capacity' => $capacity,
            'reserved' => $reserved,
            'attended' => (int) $this->attended_count,
            'free_spots' => max(0, $capacity - $reserved),
            'fill_pct' => $capacity > 0 ? min(100, (int) round($reserved / $capacity * 100)) : 0,
            'waitlist_count' => (int) $this->waitlist_count,
            'has_urgent_vacancy' => (bool) $this->has_urgent_vacancy,
        ];
    }
}
