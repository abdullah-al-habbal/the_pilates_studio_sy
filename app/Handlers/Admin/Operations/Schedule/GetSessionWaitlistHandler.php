<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Exceptions\WaitlistException;
use App\Models\WaitlistEntry;
use App\Repositories\Eloquent\Waitlist\WaitlistVacancyEloquentRepository;
use App\Services\Waitlist\WaitlistEligibilityService;
use App\Services\Waitlist\WaitlistService;

/**
 * The waitlist of a class in the schedule: whether the session takes new clients right now (and the
 * message saying why not), the live queue in order, whether each client could take a seat now,
 * and the session's open vacancies.
 */
final readonly class GetSessionWaitlistHandler
{
    public function __construct(
        private WaitlistService $waitlist,
        private WaitlistEligibilityService $eligibility,
        private WaitlistVacancyEloquentRepository $vacancies,
    ) {}

    /**
     * @throws WaitlistException unknown session (404)
     */
    public function handle(int $sessionId): array
    {
        $session = $this->waitlist->findSession($sessionId);
        $state = $this->waitlist->sessionState($session);
        $freeSpots = $this->waitlist->freeSpots($session);
        $queue = $this->waitlist->liveQueue($sessionId)->values();
        $open = $this->vacancies->openForSession($sessionId);

        $full = $state->acceptsJoins() && $queue->count() >= (int) $session->total_spots;

        return [
            'state' => $state->value,
            'state_message' => $full ? __('waitlist.admin.errors.WAITLIST_FULL') : $state->message($freeSpots, $queue->count()),
            'can_add' => $state->acceptsJoins() && ! $full,
            'waitlist_full' => $full,
            'max_entries' => (int) $session->total_spots,
            'capacity' => (int) $session->total_spots,
            'free_spots' => $freeSpots,
            'open_vacancies' => $open->count(),
            'has_urgent_vacancy' => $open->contains(fn ($vacancy) => $vacancy->isUrgent()),
            'entries' => $queue
                ->map(fn (WaitlistEntry $entry, int $index): array => [
                    'id' => $entry->id,
                    'position' => $index + 1,
                    'status' => $entry->status->value,
                    'joined_at' => $entry->joined_at?->toISOString(),
                    'added_by_staff' => $entry->added_by_admin_id !== null,
                    'offer' => $entry->pendingOffer === null ? null : [
                        'id' => (int) $entry->pendingOffer->id,
                        'expires_at' => $entry->pendingOffer->expires_at?->toISOString(),
                    ],
                    'eligible' => $entry->user !== null && $this->eligibility->canTakeSeat($entry->user),
                    'user' => $entry->user === null ? null : [
                        'id' => $entry->user->id,
                        'name' => $entry->user->fullname,
                        'phone' => $entry->user->phone_number,
                        'initial' => mb_strtoupper(mb_substr($entry->user->fullname ?? '?', 0, 1)),
                        'credits' => $this->eligibility->activeBookingFor($entry->user)?->remaining_credits ?? 0,
                    ],
                ])
                ->all(),
        ];
    }
}
