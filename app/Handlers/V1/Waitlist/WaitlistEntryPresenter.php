<?php

declare(strict_types=1);

namespace App\Handlers\V1\Waitlist;

use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Attaches the computed fields WaitlistEntryResource reads (queue position, session queue size),
 * so the resource itself runs no queries.
 */
final readonly class WaitlistEntryPresenter
{
    public function __construct(
        private WaitlistService $waitlist,
    ) {}

    public function prepare(WaitlistEntry $entry): WaitlistEntry
    {
        $entry->setAttribute('queue_position', $this->waitlist->positionOf($entry));
        $entry->setAttribute('queue_size', $entry->isLive() ? $this->waitlist->liveCount($entry->class_session_id) : null);

        return $entry;
    }

    public function prepareAll(LengthAwarePaginator $page): LengthAwarePaginator
    {
        $entries = $page->items();
        $sessionIds = collect($entries)->pluck('class_session_id')->unique()->map(intval(...))->values()->all();
        $queues = $this->waitlist->liveQueuesForSessions($sessionIds)->groupBy('class_session_id');
        foreach ($entries as $entry) {
            $queue = $queues->get($entry->class_session_id, collect());
            $position = $queue->search(fn (WaitlistEntry $queued): bool => (int) $queued->id === (int) $entry->id);
            $entry->setAttribute('queue_position', $entry->isLive() && $position !== false ? $position + 1 : null);
            $entry->setAttribute('queue_size', $entry->isLive() ? $queue->count() : null);
        }

        return $page;
    }
}
