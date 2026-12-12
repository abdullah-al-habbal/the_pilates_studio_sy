<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\WaitlistEntry;
use App\Models\WaitlistOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WaitlistEntry
 */
class WaitlistEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var WaitlistOffer|null $offer */
        $offer = $this->relationLoaded('pendingOffer') ? $this->pendingOffer : null;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'is_active' => $this->isLive(),
            // 1-based place in the queue; null once the entry is closed.
            'position' => $this->resource->getAttributes()['queue_position'] ?? null,
            'waiting_count' => $this->resource->getAttributes()['queue_size'] ?? null,
            'joined_at' => $this->joined_at?->toISOString(),
            'resolved_at' => $this->resolved_at?->toISOString(),
            'added_by_staff' => $this->added_by_admin_id !== null,
            'booking_session_id' => $this->booking_session_id,
            'offer' => $offer === null ? null : [
                'id' => $offer->id,
                'status' => $offer->status->value,
                'offered_at' => $offer->offered_at?->toISOString(),
                'expires_at' => $offer->expires_at?->toISOString(),
                'seconds_remaining' => max(0, (int) now()->diffInSeconds($offer->expires_at, false)),
            ],
            'class_session' => new ClassSessionResource($this->whenLoaded('classSession')),
        ];
    }
}
