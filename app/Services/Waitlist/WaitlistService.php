<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Enums\Api\ErrorCodeEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistOfferStatusEnum;
use App\Enums\Waitlist\WaitlistSessionStateEnum;
use App\Enums\Waitlist\WaitlistVacancyCloseReasonEnum;
use App\Enums\Waitlist\WaitlistVacancyFilledViaEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Events\Waitlist\WaitlistEntryBooked;
use App\Events\Waitlist\WaitlistEntryClosed;
use App\Events\Waitlist\WaitlistOfferEnded;
use App\Events\Waitlist\WaitlistSeatFreed;
use App\Exceptions\WaitlistException;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Repositories\Eloquent\BookingSession\BookingSessionEloquentRepository;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistEntryEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistOfferEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistVacancyEloquentRepository;
use App\Services\BookingSession\CancellationPolicyService;
use App\Services\Log\LoggingService;
use App\Support\Time\StudioTime;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-session waitlist: join, leave, admin add/remove, recording freed seats, and closing entries
 * whose session started or can no longer run.
 *
 * Lock order (same as BookingSessionService::reserve): class_sessions row first, then waitlist rows,
 * then bookings. Every write that changes a session's waitlist holds that session's row lock.
 * join() is the one exception: it locks the client's users row before the class_sessions rows, so
 * that one client's joins (and the per-client limit / overlap check) serialise.
 *
 * Always on: there is no setting that switches the waitlist off. Whether one session takes new
 * clients is sessionState().
 */
final readonly class WaitlistService
{
    public function __construct(
        private WaitlistEntryEloquentRepository $entries,
        private WaitlistVacancyEloquentRepository $vacancies,
        private WaitlistOfferEloquentRepository $offers,
        private ClassSessionEloquentRepository $classSessions,
        private BookingSessionEloquentRepository $bookingSessions,
        private WaitlistSettings $settings,
        private WaitlistTimingService $timing,
        private WaitlistEligibilityService $eligibility,
        private WaitlistAdminAlertService $adminAlerts,
        private CancellationPolicyService $cancellationPolicy,
        private LoggingService $logger,
    ) {}

    // ─── Client and admin actions ────────────────────────────────────────────

    /**
     * Puts a client at the end of a full session's waitlist. $admin is set when staff add them.
     *
     * Refused when the waitlist already holds as many live entries as the session has spots, and when
     * the client waits for another session that overlaps in time. $replaceEntryId answers that second
     * refusal: the overlapping entry is closed (`left`) and the new one created in the same transaction.
     *
     * Lock order: the client's `users` row (serialises that client's joins, so the per-client limit and
     * the overlap check cannot be raced), then the involved `class_sessions` rows in ascending id, then
     * waitlist rows.
     *
     * @throws WaitlistException
     */
    public function join(User $user, int $classSessionId, ?User $admin = null, ?int $replaceEntryId = null): WaitlistEntry
    {
        try {
            return DB::transaction(function () use ($user, $classSessionId, $admin, $replaceEntryId): WaitlistEntry {
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                $probe = $this->classSessions->findWithTrashed($classSessionId)
                    ?? throw new WaitlistException(ErrorCodeEnum::WAITLIST_NOT_AVAILABLE, __('waitlist.states.not_found'));

                $lockIds = $this->entries->liveOverlappingForUser($user->id, $probe)
                    ->pluck('class_session_id')
                    ->push($probe->id)
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->sort()
                    ->values();

                $session = null;
                foreach ($lockIds as $id) {
                    $locked = $this->classSessions->findWithTrashedForUpdate($id);
                    $session = $id === (int) $probe->id ? $locked : $session;
                }
                $session ??= throw new WaitlistException(ErrorCodeEnum::WAITLIST_NOT_AVAILABLE, __('waitlist.states.not_found'));

                $this->assertSessionAcceptsWaitlist($session);
                $this->assertWaitlistHasRoom($user, $session);

                $conflicts = $this->entries->liveOverlappingForUser($user->id, $session);

                if ($replaceEntryId !== null && $conflicts->isNotEmpty()) {
                    if ($conflicts->count() > 1 || (int) $conflicts->first()->id !== $replaceEntryId) {
                        throw $this->timeConflict($conflicts->first());
                    }

                    $this->closeOne((int) $conflicts->first()->class_session_id, $replaceEntryId, WaitlistEntryStatusEnum::LEFT);
                    $conflicts = new Collection;
                }

                $this->assertUserMayJoin($user, $session);

                if ($conflicts->isNotEmpty()) {
                    throw $this->timeConflict($conflicts->first());
                }

                $entry = $this->entries->create([
                    'class_session_id' => $session->id,
                    'user_id' => $user->id,
                    'status' => WaitlistEntryStatusEnum::WAITING->value,
                    'joined_at' => now(),
                    'added_by_admin_id' => $admin?->id,
                ]);

                $this->logger->info('[Waitlist] Joined', [
                    'entry_id' => $entry->id,
                    'class_session_id' => $session->id,
                    'user_id' => $user->id,
                    'added_by_admin_id' => $admin?->id,
                    'replaced_entry_id' => $replaceEntryId,
                ]);

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            throw new WaitlistException(ErrorCodeEnum::ALREADY_ON_WAITLIST);
        }
    }

    /**
     * The client takes themselves off a waitlist.
     *
     * @throws WaitlistException
     */
    public function leave(User $user, int $entryId): WaitlistEntry
    {
        $probe = $this->entries->find($entryId);

        if ($probe === null || (int) $probe->user_id !== (int) $user->id) {
            throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
        }

        return $this->closeOne($probe->class_session_id, $entryId, WaitlistEntryStatusEnum::LEFT);
    }

    /**
     * Staff take a client off a session's waitlist.
     *
     * @throws WaitlistException
     */
    public function removeByAdmin(int $classSessionId, int $entryId, User $admin): WaitlistEntry
    {
        if ($this->entries->findForSession($classSessionId, $entryId) === null) {
            throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
        }

        return $this->closeOne($classSessionId, $entryId, WaitlistEntryStatusEnum::REMOVED, ['removed_by_admin_id' => $admin->id]);
    }

    // ─── Reads ───────────────────────────────────────────────────────────────

    public function findForUser(int $userId, int $entryId): WaitlistEntry
    {
        return $this->entries->findForUser($userId, $entryId)
            ?? throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
    }

    public function paginateForUser(int $userId, bool $live, int $perPage, array $filters = []): LengthAwarePaginator
    {
        return $this->entries->paginateForUser($userId, $live, $perPage, $filters);
    }

    public function positionOf(WaitlistEntry $entry): ?int
    {
        return $entry->isLive() ? $this->entries->positionOf($entry) : null;
    }

    public function liveCount(int $classSessionId): int
    {
        return $this->entries->countLiveForSession($classSessionId);
    }

    public function liveEntryFor(int $userId, int $classSessionId): ?WaitlistEntry
    {
        return $this->entries->findLiveForUserAndSession($userId, $classSessionId);
    }

    /**
     * @return Collection<int, WaitlistEntry>
     */
    public function liveQueue(int $classSessionId): Collection
    {
        return $this->entries->liveForSession($classSessionId);
    }

    /** @param list<int> $sessionIds @return Collection<int, WaitlistEntry> */
    public function liveQueuesForSessions(array $sessionIds): Collection
    {
        return $this->entries->liveForSessions($sessionIds);
    }

    /** @return array{active_count:int,pending_offers:list<array{entry_id:int,class_session_id:int,expires_at:string|null}>} */
    public function profileSummary(int $userId): array
    {
        return [
            'active_count' => $this->entries->activeCountForUser($userId),
            'pending_offers' => array_map(static fn ($offer): array => [
                'entry_id' => (int) $offer->entry_id,
                'class_session_id' => (int) ($offer->entry?->class_session_id ?? 0),
                'expires_at' => $offer->expires_at?->toISOString(),
            ], $this->offers->pendingForUser($userId)),
        ];
    }

    /**
     * Whether the session's waitlist takes new clients right now, and why not (ignores who is
     * asking). $reserved skips the count when the caller already knows it.
     */
    public function sessionState(ClassSession $session, ?int $reserved = null, ?int $held = null): WaitlistSessionStateEnum
    {
        $session->loadMissing('class');
        $capacity = (int) $session->total_spots;

        return match (true) {
            $session->trashed() || $session->status === ClassSessionStatusEnum::CANCELLED => WaitlistSessionStateEnum::CANCELLED,
            $session->class === null || $session->class->trashed() || ! $session->class->isActive() => WaitlistSessionStateEnum::CLASS_INACTIVE,
            ! $session->isScheduled() || ! $session->is_upcoming => WaitlistSessionStateEnum::STARTED,
            $capacity <= 0 => WaitlistSessionStateEnum::NO_CAPACITY,
            ($reserved ?? $this->classSessions->countReserved($session->id)) + ($held ?? $this->heldSpots($session)) < $capacity => WaitlistSessionStateEnum::FREE_SPOTS,
            ! $this->settings->allowInsideCancellationWindow() && $this->cancellationPolicy->isInsideWindow($session) => WaitlistSessionStateEnum::JOIN_WINDOW_CLOSED,
            default => WaitlistSessionStateEnum::OPEN,
        };
    }

    public function heldSpots(ClassSession $session): int
    {
        return $this->vacancies->heldCounts([(int) $session->id])[(int) $session->id] ?? 0;
    }

    public function bookableSpots(ClassSession $session): int
    {
        return max(0, $this->freeSpots($session) - $this->heldSpots($session));
    }

    /**
     * The session for the admin waitlist tab, soft-deleted ones included (they show as cancelled).
     *
     * @throws WaitlistException
     */
    public function findSession(int $classSessionId): ClassSession
    {
        return $this->classSessions->findWithTrashed($classSessionId)
            ?? throw new WaitlistException(ErrorCodeEnum::NOT_FOUND, __('waitlist.states.not_found'));
    }

    /** Seats not reserved yet (0 when the session is full, over capacity or deleted). */
    public function freeSpots(ClassSession $session): int
    {
        if ($session->trashed()) {
            return 0; // countReserved() only finds sessions that are not deleted.
        }

        return max(0, (int) $session->total_spots - $this->classSessions->countReserved($session->id));
    }

    /**
     * @param  iterable<ClassSession>  $sessions
     *
     * @return array<int, array<string, mixed>>
     */
    public function sessionCards(iterable $sessions, ?int $userId): array
    {
        $sessions = collect($sessions)->keyBy(fn (ClassSession $session): int => (int) $session->id);
        $ids = $sessions->keys()->all();

        if ($ids === []) {
            return [];
        }

        $held = $this->vacancies->heldCounts($ids);
        $counts = $this->entries->liveCountsForSessions($ids);
        $user = $userId !== null ? User::withTrashed()->find($userId) : null;
        $mine = $user !== null ? $this->entries->liveForUserInSessions($user->id, $ids) : new Collection;
        $reservedIn = $user !== null ? array_flip($this->bookingSessions->reservedSessionIdsForUser($user->id, $ids)) : [];
        $clientBlocker = $user !== null ? $this->clientBlocker($user) : null;
        $liveEntries = $user !== null ? $this->entries->liveWithSessionsForUser($user->id) : new Collection;
        $cards = [];

        foreach ($sessions as $id => $session) {
            $free = $session->trashed() ? 0 : (int) $session->available_spots;
            $heldHere = min($free, $held[$id] ?? 0);
            $state = $this->sessionState($session, reserved: (int) $session->total_spots - $free, held: $heldHere);
            /** @var WaitlistEntry|null $entry */
            $entry = $mine->get($id);
            $offer = $entry?->pendingOffer;

            $capacity = (int) $session->total_spots;
            $waiting = $counts[$id] ?? 0;
            $clash = $entry === null && $state->acceptsJoins()
                ? $liveEntries->first(fn (WaitlistEntry $other): bool => $this->sessionsOverlap($other->classSession, $session))
                : null;

            $blocker = match (true) {
                $entry !== null => 'already_waiting',
                isset($reservedIn[$id]) => 'already_reserved',
                ! $state->acceptsJoins() => $state->value,
                $user === null => 'login_required',
                $waiting >= $capacity => 'waitlist_full',
                $clientBlocker !== null && $clientBlocker !== 'limit_reached' => $clientBlocker,
                $clash !== null => 'time_conflict',
                default => $clientBlocker,
            };

            $cards[$id] = [
                'available' => $state->acceptsJoins(),
                'state' => $state->value,
                'count' => $waiting,
                'max_entries' => $capacity,
                'conflict' => $blocker === 'time_conflict' ? $this->conflictPayload($clash) : null,
                'held_spots' => $heldHere,
                'bookable_spots' => max(0, $free - $heldHere),
                'can_join' => $blocker === null,
                'join_blocker' => $blocker,
                'join_eligible' => $blocker === null,
                'join_blocker_message' => $this->joinBlockerMessage($blocker, $state, $free, $waiting, $clash),
                'my_entry' => $entry === null ? null : [
                    'id' => $entry->id,
                    'status' => $entry->status->value,
                    'status_label' => $entry->status->getLabel(),
                    'position' => $this->entries->positionOf($entry),
                    'offer' => $offer === null ? null : [
                        'id' => $offer->id,
                        'expires_at' => $offer->expires_at?->toISOString(),
                        'seconds_remaining' => max(0, (int) now()->diffInSeconds($offer->expires_at, false)),
                    ],
                ],
            ];
        }

        return $cards;
    }

    private function joinBlockerMessage(
        ?string $blocker,
        WaitlistSessionStateEnum $state,
        int $freeSpots,
        int $waiting,
        ?WaitlistEntry $conflict,
    ): ?string {
        if ($blocker === null) {
            return null;
        }

        if ($blocker === $state->value) {
            return $state->message($freeSpots, $waiting);
        }

        if ($blocker === 'time_conflict' && $conflict !== null) {
            $payload = $this->conflictPayload($conflict);

            return __('waitlist.errors.WAITLIST_TIME_CONFLICT', [
                'class' => $payload['class_title'],
                'time' => $payload['time_label'],
            ]);
        }

        return match ($blocker) {
            'already_waiting' => __('waitlist.errors.ALREADY_ON_WAITLIST'),
            'already_reserved' => __('waitlist.errors.ALREADY_RESERVED'),
            'login_required' => __('waitlist.errors.LOGIN_REQUIRED'),
            'waitlist_full' => __('waitlist.errors.WAITLIST_FULL'),
            'no_credits' => __('waitlist.errors.NO_ACTIVE_BOOKING'),
            'frozen' => __('waitlist.errors.FROZEN_USER'),
            'deactivated' => __('waitlist.errors.DEACTIVATED_USER'),
            'not_customer' => __('waitlist.errors.OPERATION_NOT_ALLOWED'),
            'limit_reached' => __('waitlist.errors.WAITLIST_LIMIT_REACHED'),
            default => __('waitlist.states.not_found'),
        };
    }

    // ─── Seat events (called inside the caller's transaction, session row locked) ──

    /**
     * Records seats that became free while clients were waiting: one vacancy per seat, at most one
     * per live entry not already covered by an open vacancy. Urgent vacancies alert the admins after
     * the transaction commits.
     */
    public function onSeatsFreed(
        ClassSession $lockedSession,
        int $seats,
        WaitlistVacancySourceEnum $source,
        ?int $freedByBookingSessionId = null,
    ): void {
        if ($seats <= 0) {
            return;
        }

        if (! $lockedSession->isScheduled() || $lockedSession->trashed() || ! $lockedSession->is_upcoming) {
            return;
        }

        $live = $this->entries->liveForSession($lockedSession->id);

        if ($live->isEmpty()) {
            return;
        }

        $toOpen = min($seats, $live->count() - $this->vacancies->countOpen($lockedSession->id));

        if ($toOpen <= 0) {
            return;
        }

        $eligible = $this->eligibility->countEligible($live);
        $required = $this->timing->requiredMinutes($eligible);
        $mode = $this->timing->modeFor($lockedSession, $eligible);
        $now = now();
        $urgent = [];

        for ($i = 0; $i < $toOpen; $i++) {
            $vacancy = $this->vacancies->create([
                'class_session_id' => $lockedSession->id,
                'source' => $source->value,
                'freed_by_booking_session_id' => $freedByBookingSessionId,
                'mode' => $mode->value,
                'status' => WaitlistVacancyStatusEnum::OPEN->value,
                'waiting_count_at_open' => $live->count(),
                'required_minutes_at_open' => $required,
                'opened_at' => $now,
            ]);

            if ($mode === WaitlistVacancyModeEnum::URGENT) {
                $urgent[] = $vacancy;
            }
        }

        $this->logger->info('[Waitlist] Seats freed', [
            'class_session_id' => $lockedSession->id,
            'source' => $source->value,
            'vacancies' => $toOpen,
            'mode' => $mode->value,
            'waiting' => $live->count(),
            'eligible' => $eligible,
            'required_minutes' => $required,
            'minutes_until_start' => $this->timing->minutesUntilStart($lockedSession),
        ]);

        foreach ($urgent as $vacancy) {
            DB::afterCommit(fn () => $this->adminAlerts->urgentVacancy($vacancy));
        }
        DB::afterCommit(fn () => event(new WaitlistSeatFreed((int) $lockedSession->id)));
    }

    /**
     * After a capacity change: open vacancies can never exceed the seats actually free. The newest
     * go first (urgent before automatic); their pending offers are withdrawn and the entries keep
     * their place in the queue.
     */
    public function reconcileVacanciesWithCapacity(ClassSession $lockedSession): int
    {
        $free = max(0, (int) $lockedSession->total_spots - $this->classSessions->countReserved($lockedSession->id));
        $excess = $this->vacancies->countOpen($lockedSession->id) - $free;

        if ($excess <= 0) {
            return 0;
        }

        $ids = $this->vacancies->newestOpenIds($lockedSession->id, $excess);
        $now = now();

        foreach ($this->offers->pendingForVacancies($ids) as $pending) {
            $this->offers->update($pending, ['status' => WaitlistOfferStatusEnum::WITHDRAWN, 'responded_at' => $now]);
            $entry = $this->entries->findForSession($lockedSession->id, (int) $pending->entry_id, true);
            if ($entry?->status === WaitlistEntryStatusEnum::OFFERED) {
                $this->entries->update($entry, ['status' => WaitlistEntryStatusEnum::WAITING]);
                DB::afterCommit(fn () => event(new WaitlistOfferEnded((int) $pending->id)));
            }
        }
        $closed = $this->vacancies->closeOpen(
            $lockedSession->id,
            WaitlistVacancyStatusEnum::WITHDRAWN,
            WaitlistVacancyCloseReasonEnum::CAPACITY_REDUCED,
            $now,
            $ids,
        );

        $this->logger->info('[Waitlist] Vacancies withdrawn after capacity change', [
            'class_session_id' => $lockedSession->id,
            'withdrawn' => $closed,
            'free_seats' => $free,
        ]);

        return $closed;
    }

    public function onSeatTaken(
        ClassSession $lockedSession,
        int $userId,
        int $bookingId,
        int $bookingSessionId,
        WaitlistVacancyFilledViaEnum $via,
    ): void {
        $now = now();
        $byStaff = $via === WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN;
        $entry = $this->entries->findLiveForUserAndSession($userId, $lockedSession->id);
        $claimed = 0;

        if ($entry !== null) {
            $pending = $this->offers->findPendingForEntry($entry->id, true);

            if ($pending !== null) {
                $this->offers->update($pending, ['status' => WaitlistOfferStatusEnum::ACCEPTED, 'responded_at' => $now]);
                $claimed = $this->vacancies->markFilled(
                    [(int) $pending->vacancy_id],
                    $byStaff ? WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN : WaitlistVacancyFilledViaEnum::WAITLIST_CLAIM,
                    $now,
                    $entry->id,
                    $bookingSessionId,
                    (int) $pending->id,
                );
                $status = $byStaff ? WaitlistEntryStatusEnum::BOOKED_BY_ADMIN : WaitlistEntryStatusEnum::BOOKED;
                $entryId = (int) $entry->id;
                DB::afterCommit(fn () => event(new WaitlistEntryBooked($entryId)));
            } else {
                $status = WaitlistEntryStatusEnum::BOOKED_DIRECTLY;
            }

            $this->entries->close([$entry->id], $status, $now, [
                'booking_id' => $bookingId,
                'booking_session_id' => $bookingSessionId,
                'accepted_offer_id' => $pending?->id,
            ]);
        }

        $open = $this->vacancies->countOpen($lockedSession->id);
        $excess = 0;
        $filled = 0;

        if ($open > 0 && ! $lockedSession->trashed()) {
            $free = max(0, (int) $lockedSession->total_spots - $this->classSessions->countReserved($lockedSession->id));
            $excess = $open - $free;
        }

        if ($excess > 0) {
            $ids = $this->vacancies->openIdsToFill($lockedSession->id, $excess);

            foreach ($this->offers->pendingForVacancies($ids) as $other) {
                $this->offers->update($other, ['status' => WaitlistOfferStatusEnum::WITHDRAWN, 'responded_at' => $now]);
                $offeredEntry = $this->entries->findForSession($lockedSession->id, (int) $other->entry_id, true);

                if ($offeredEntry?->status === WaitlistEntryStatusEnum::OFFERED) {
                    $this->entries->update($offeredEntry, ['status' => WaitlistEntryStatusEnum::WAITING]);
                    $otherId = (int) $other->id;
                    DB::afterCommit(fn () => event(new WaitlistOfferEnded($otherId)));
                }
            }

            $filled = $this->vacancies->markFilled($ids, $via, $now, $entry?->id, $bookingSessionId);
        }

        if ($entry !== null || $filled > 0 || $claimed > 0) {
            $this->logger->info('[Waitlist] Seat taken', [
                'class_session_id' => $lockedSession->id,
                'user_id' => $userId,
                'booking_session_id' => $bookingSessionId,
                'entry_id' => $entry?->id,
                'offer_claimed' => $claimed > 0,
                'vacancies_filled' => $filled,
                'filled_via' => $via->value,
            ]);
        }
    }

    // ─── Closing ─────────────────────────────────────────────────────────────

    /**
     * Closes every live entry, pending offer and open vacancy of a cancelled or deleted session.
     */
    public function closeForCancelledSession(int $classSessionId): int
    {
        return DB::transaction(function () use ($classSessionId): int {
            if ($this->classSessions->findWithTrashedForUpdate($classSessionId) === null) {
                return 0;
            }

            return $this->closeSessionLocked(
                $classSessionId,
                WaitlistEntryStatusEnum::CLOSED_SESSION_CANCELLED,
                WaitlistVacancyStatusEnum::WITHDRAWN,
                WaitlistVacancyCloseReasonEnum::SESSION_CANCELLED,
            );
        });
    }

    /**
     * The every-minute sweep: closes entries of sessions that started or can no longer run, and of
     * accounts that were deleted or deactivated.
     *
     * @return array{sessions: int, entries: int, accounts: int}
     */
    public function sweep(?CarbonInterface $studioNow = null): array
    {
        $studioNow ??= StudioTime::now();
        $sessionIds = array_values(array_unique(array_merge(
            $this->entries->sessionIdsToSweep($studioNow),
            $this->sessionIdsWithStaleVacancies($studioNow),
        )));
        $closedEntries = 0;

        foreach ($sessionIds as $sessionId) {
            $closedEntries += DB::transaction(function () use ($sessionId): int {
                $session = $this->classSessions->findWithTrashedForUpdate($sessionId);

                if ($session === null) {
                    return 0;
                }

                if ($this->sessionCannotRun($session)) {
                    return $this->closeSessionLocked(
                        $sessionId,
                        WaitlistEntryStatusEnum::CLOSED_SESSION_CANCELLED,
                        WaitlistVacancyStatusEnum::WITHDRAWN,
                        WaitlistVacancyCloseReasonEnum::SESSION_CANCELLED,
                    );
                }

                if ($session->is_upcoming) {
                    return 0;
                }

                // Started. Anyone still waiting either never saw a seat free up, or a seat freed
                // and went to someone else (earlier in the queue, an admin pick, or a direct booking).
                $status = $this->vacancies->existsForSession($sessionId)
                    ? WaitlistEntryStatusEnum::CLOSED_SEAT_TO_OTHER
                    : WaitlistEntryStatusEnum::CLOSED_NO_VACANCY;

                return $this->closeSessionLocked(
                    $sessionId,
                    $status,
                    WaitlistVacancyStatusEnum::UNFILLED,
                    WaitlistVacancyCloseReasonEnum::SESSION_STARTED,
                );
            });
        }

        $closedAccounts = 0;

        foreach ($this->entries->liveIdsOfClosedAccountsBySession() as $sessionId => $entryIds) {
            $closedAccounts += DB::transaction(function () use ($sessionId, $entryIds): int {
                $this->classSessions->findWithTrashedForUpdate($sessionId);
                $now = now();
                $this->offers->endPendingForEntries($entryIds, WaitlistOfferStatusEnum::WITHDRAWN, $now);

                // close() only touches rows that are still live, so a racing leave/remove is safe.
                return $this->entries->close($entryIds, WaitlistEntryStatusEnum::CLOSED_ACCOUNT, $now);
            });
        }

        if ($sessionIds !== [] || $closedAccounts > 0) {
            $this->logger->info('[Waitlist] Sweep', [
                'sessions' => count($sessionIds),
                'entries' => $closedEntries,
                'accounts' => $closedAccounts,
            ]);
        }

        $offerService = app(WaitlistOfferService::class);
        $expiredOffers = $offerService->expireDue();
        $dispatches = 0;
        foreach ($this->vacancies->sessionIdsWithOpenVacancies() as $sessionId) {
            $dispatches += $offerService->dispatchOffers($sessionId);
        }

        return ['sessions' => count($sessionIds), 'entries' => $closedEntries, 'accounts' => $closedAccounts, 'offers_expired' => $expiredOffers, 'offers_sent' => $dispatches];
    }

    // ─── Internals ───────────────────────────────────────────────────────────

    private function closeOne(int $classSessionId, int $entryId, WaitlistEntryStatusEnum $status, array $extra = []): WaitlistEntry
    {
        return DB::transaction(function () use ($classSessionId, $entryId, $status, $extra): WaitlistEntry {
            $this->classSessions->findWithTrashedForUpdate($classSessionId);

            $entry = $this->entries->findForSession($classSessionId, $entryId, true)
                ?? throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);

            if (! $entry->isLive()) {
                throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_CLOSED);
            }

            $now = now();

            $offerStatus = $status === WaitlistEntryStatusEnum::LEFT
                ? WaitlistOfferStatusEnum::DECLINED
                : WaitlistOfferStatusEnum::WITHDRAWN;
            $pending = $this->offers->findPendingForEntry($entry->id, true);
            if ($pending !== null) {
                $this->offers->update($pending, ['status' => $offerStatus, 'responded_at' => $now]);
                $pendingId = (int) $pending->id;
                DB::afterCommit(fn () => event($status === WaitlistEntryStatusEnum::LEFT
                    ? new WaitlistOfferEnded($pendingId)
                    : new WaitlistSeatFreed($classSessionId)));
            }
            $this->entries->close([$entry->id], $status, $now, $extra);
            if ($status === WaitlistEntryStatusEnum::REMOVED) {
                DB::afterCommit(fn () => event(new WaitlistEntryClosed((int) $entry->id, 'removed')));
            }

            $this->logger->info('[Waitlist] Entry closed', [
                'entry_id' => $entry->id,
                'class_session_id' => $classSessionId,
                'status' => $status->value,
            ] + $extra);

            return $entry->refresh();
        });
    }

    private function closeSessionLocked(
        int $classSessionId,
        WaitlistEntryStatusEnum $entryStatus,
        WaitlistVacancyStatusEnum $vacancyStatus,
        WaitlistVacancyCloseReasonEnum $vacancyReason,
    ): int {
        $now = now();
        $ids = $this->entries->liveForSession($classSessionId, true)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $this->offers->endPendingForEntries($ids, WaitlistOfferStatusEnum::WITHDRAWN, $now);
        $closed = $this->entries->close($ids, $entryStatus, $now);
        $this->vacancies->closeOpen($classSessionId, $vacancyStatus, $vacancyReason, $now);
        foreach ($ids as $entryId) {
            DB::afterCommit(fn () => event(new WaitlistEntryClosed((int) $entryId, 'closed')));
        }

        return $closed;
    }

    private function sessionCannotRun(ClassSession $session): bool
    {
        return $session->trashed()
            || $session->status === ClassSessionStatusEnum::CANCELLED
            || $session->class === null
            || $session->class->trashed()
            || ! $session->class->isActive();
    }

    /**
     * Sessions holding open vacancies that are past their start or can no longer run, even when
     * no live entry is left (for example the last client left after the seat freed).
     *
     * @return list<int>
     */
    private function sessionIdsWithStaleVacancies(CarbonInterface $studioNow): array
    {
        $ids = $this->vacancies->sessionIdsWithOpenVacancies();

        if ($ids === []) {
            return [];
        }

        return ClassSession::withTrashed()
            ->with('class')
            ->whereIn('id', $ids)
            ->get()
            ->filter(fn (ClassSession $session): bool => $this->sessionCannotRun($session) || ! $session->is_upcoming)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * A waitlist only takes clients for a scheduled, upcoming, full session of an active class.
     * The message says which rule refused, in the request's language.
     *
     * @throws WaitlistException
     */
    private function assertSessionAcceptsWaitlist(ClassSession $session): void
    {
        $state = $this->sessionState($session);

        if (! $state->acceptsJoins()) {
            throw new WaitlistException(
                ErrorCodeEnum::WAITLIST_NOT_AVAILABLE,
                $state->message($this->bookableSpots($session)),
            );
        }
    }

    /**
     * A session's waitlist holds at most as many live entries (waiting + offered) as the session has spots.
     * Lowering the capacity below the current count removes nobody; it only stops new joins.
     *
     * @throws WaitlistException
     */
    private function assertWaitlistHasRoom(User $user, ClassSession $session): void
    {
        // A client who already waits or holds a booking gets that more useful refusal from assertUserMayJoin.
        if ($this->entries->findLiveForUserAndSession($user->id, $session->id) !== null
            || $this->bookingSessions->existsForUserAndClassSession($user->id, $session->id)) {
            return;
        }

        if ($this->entries->countLiveForSession($session->id) >= (int) $session->total_spots) {
            throw new WaitlistException(ErrorCodeEnum::WAITLIST_FULL);
        }
    }

    private function sessionsOverlap(?ClassSession $a, ClassSession $b): bool
    {
        return $a !== null
            && (int) $a->id !== (int) $b->id
            && $a->date->format('Y-m-d') === $b->date->format('Y-m-d')
            && (string) $a->start_time < (string) $b->end_time
            && (string) $a->end_time > (string) $b->start_time;
    }

    private function timeConflict(WaitlistEntry $entry): WaitlistException
    {
        $conflict = $this->conflictPayload($entry);

        return new WaitlistException(
            ErrorCodeEnum::WAITLIST_TIME_CONFLICT,
            replace: ['class' => $conflict['class_title'], 'time' => $conflict['time_label']],
            conflict: $conflict,
        );
    }

    /**
     * Structured description of the overlapping entry, returned to clients and staff.
     *
     * @return array<string, mixed>
     */
    public function conflictPayload(WaitlistEntry $entry): array
    {
        $session = $entry->classSession;
        $start = substr((string) $session->start_time, 0, 5);
        $end = substr((string) $session->end_time, 0, 5);

        return [
            'entry_id' => (int) $entry->id,
            'status' => $entry->status->value,
            'class_session_id' => (int) $session->id,
            'class_title' => (string) ($session->class?->title ?? ''),
            'date' => $session->date->format('Y-m-d'),
            'start_time' => $start,
            'end_time' => $end,
            'starts_at' => $session->startsAt()?->toISOString(),
            'ends_at' => $session->endsAt()?->toISOString(),
            'time_label' => $session->date->format('Y-m-d') . ' ' . $start . '-' . $end,
        ];
    }

    /**
     * @throws WaitlistException
     */
    private function assertUserMayJoin(User $user, ClassSession $session): void
    {
        $blocker = $this->clientBlocker($user);

        if ($blocker === null || in_array($blocker, ['no_credits', 'limit_reached'], true)) {
            $blocker = match (true) {
                $this->bookingSessions->existsForUserAndClassSession($user->id, $session->id) => 'already_reserved',
                $this->entries->findLiveForUserAndSession($user->id, $session->id) !== null => 'already_waiting',
                default => $blocker,
            };
        }

        if ($blocker === null) {
            return;
        }

        throw match ($blocker) {
            'deactivated' => new WaitlistException(ErrorCodeEnum::DEACTIVATED_USER),
            'frozen' => new WaitlistException(ErrorCodeEnum::FROZEN_USER),
            'not_customer' => new WaitlistException(ErrorCodeEnum::OPERATION_NOT_ALLOWED),
            'already_reserved' => new WaitlistException(ErrorCodeEnum::ALREADY_RESERVED),
            'already_waiting' => new WaitlistException(ErrorCodeEnum::ALREADY_ON_WAITLIST),
            'no_credits' => new WaitlistException(ErrorCodeEnum::NO_ACTIVE_BOOKING),
            default => new WaitlistException(ErrorCodeEnum::WAITLIST_LIMIT_REACHED),
        };
    }

    private function clientBlocker(User $user): ?string
    {
        $max = $this->settings->maxActivePerUser();

        return match (true) {
            $user->trashed() || $user->status === UserStatusEnum::DEACTIVATED => 'deactivated',
            $user->status === UserStatusEnum::FROZEN => 'frozen',
            ! $user->isCustomer() => 'not_customer',
            $this->settings->joinRequiresCredits() && $this->eligibility->activeBookingFor($user) === null => 'no_credits',
            $max > 0 && $this->entries->countLiveForUser($user->id) >= $max => 'limit_reached',
            default => null,
        };
    }
}
