<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations;

use App\Models\ClassSession;
use App\Support\Time\StudioTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One selectable past session in the historical backfill picker.
 *
 * @property-read ClassSession $resource
 */
final class BackfillSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $session = $this->resource;
        $class = $session->class;

        return [
            'id' => $session->id,
            'date' => $session->date->toDateString(),
            'start_time' => StudioTime::clock($session->start_time),
            'end_time' => StudioTime::clock($session->end_time),
            'class_title' => $class?->getTranslation('title', app()->getLocale()),
            'instructor_name' => $class?->instructor?->name,
            'category_name' => $class?->category?->getTranslation('name', app()->getLocale(), false)
                ?: $class?->category?->getTranslation('name', 'en', false),
            'total_spots' => $session->total_spots,
            // Context only. Capacity does not block a backfill — the class already happened, so a
            // full session is a historical fact rather than a reason to refuse the record.
            'reserved_count' => (int) ($session->booking_sessions_count ?? 0),
        ];
    }
}
