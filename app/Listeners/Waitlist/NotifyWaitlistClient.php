<?php

declare(strict_types=1);

namespace App\Listeners\Waitlist;

use App\Enums\Waitlist\WaitlistOfferStatusEnum;
use App\Events\Waitlist\WaitlistEntryBooked;
use App\Events\Waitlist\WaitlistEntryClosed;
use App\Events\Waitlist\WaitlistOfferEnded;
use App\Events\Waitlist\WaitlistOfferSent;
use App\Models\WaitlistEntry;
use App\Models\WaitlistOffer;
use App\Notifications\WaitlistNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

final class NotifyWaitlistClient implements ShouldQueue
{
    public function handle(WaitlistOfferSent|WaitlistOfferEnded|WaitlistEntryBooked|WaitlistEntryClosed $event): void
    {
        if ($event instanceof WaitlistOfferSent) {
            $offer = WaitlistOffer::query()->with('entry')->find($event->offerId);
            if ($offer?->entry?->user) {
                $offer->entry->user->notify(new WaitlistNotification('waitlist_offer', $this->offerData($offer)));
            }

            return;
        }
        if ($event instanceof WaitlistOfferEnded) {
            $offer = WaitlistOffer::query()->with('entry')->find($event->offerId);
            if ($offer?->entry?->user && $offer->status === WaitlistOfferStatusEnum::EXPIRED) {
                $offer->entry->user->notify(new WaitlistNotification('waitlist_offer_expired', $this->offerData($offer)));
            } elseif ($offer?->entry?->user && $offer->status === WaitlistOfferStatusEnum::WITHDRAWN) {
                $offer->entry->user->notify(new WaitlistNotification('waitlist_offer_withdrawn', $this->offerData($offer)));
            }

            return;
        }
        $entry = WaitlistEntry::query()->with('user')->find($event->entryId);
        if ($entry?->user === null) {
            return;
        }
        if ($event instanceof WaitlistEntryBooked) {
            $entry->user->notify(new WaitlistNotification('waitlist_booked', $this->entryData($entry)));
        } else {
            $type = $event->reason === 'removed' ? 'waitlist_removed' : 'waitlist_closed';
            $entry->user->notify(new WaitlistNotification($type, $this->entryData($entry)));
        }
    }

    /** @return array<string, int|string|null> */
    private function offerData(WaitlistOffer $offer): array
    {
        return [
            'entry_id' => (int) $offer->entry_id,
            'class_session_id' => (int) ($offer->entry?->class_session_id ?? 0),
            'offer_id' => (int) $offer->id,
            'expires_at' => $offer->expires_at?->toISOString(),
        ];
    }

    /** @return array<string, int|string|null> */
    private function entryData(WaitlistEntry $entry): array
    {
        return ['entry_id' => (int) $entry->id, 'class_session_id' => (int) $entry->class_session_id];
    }
}
