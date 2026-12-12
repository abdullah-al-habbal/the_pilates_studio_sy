<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations;

use App\Models\WaitlistEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One waitlist entry as staff see it in the Client Workspace. `actions` lists what staff may do
 * with the entry in its current status: a live entry (waiting or offered) can be removed; a closed
 * entry is history and has none.
 *
 * @mixin WaitlistEntry
 */
class ClientWaitlistEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();
        $session = $this->classSession;
        $class = $session?->class;
        $offer = $this->relationLoaded('pendingOffer') ? $this->pendingOffer : null;
        $attributes = $this->resource->getAttributes();

        return [
            'id' => $this->id,
            'session_id' => $this->class_session_id,
            'status' => $this->status->value,
            'status_label' => __('waitlist.admin.statuses.' . $this->status->value),
            'is_live' => $this->isLive(),
            'actions' => $this->isLive() ? ['remove'] : [],
            'position' => $attributes['queue_position'] ?? null,
            'queue_size' => $attributes['queue_size'] ?? null,
            'joined_at' => $this->joined_at?->toISOString(),
            'resolved_at' => $this->resolved_at?->toISOString(),
            'added_by_staff' => $this->added_by_admin_id !== null,
            'offer_expires_at' => $offer?->expires_at?->toISOString(),
            'class_title' => $class?->getTranslation('title', $locale, false) ?: $class?->getTranslation('title', 'en'),
            'instructor' => $class?->instructor?->getTranslation('name', $locale, false) ?: $class?->instructor?->getTranslation('name', 'en'),
            'category' => $class?->category?->getTranslation('name', $locale, false) ?: $class?->category?->getTranslation('name', 'en'),
            'session_date' => $session?->date?->format('Y-m-d'),
            'start_time' => $session?->start_time,
            'end_time' => $session?->end_time,
        ];
    }
}
