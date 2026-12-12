<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Waitlist;

use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Models\ClassSession;
use App\Models\WaitlistEntry;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class WaitlistEntryEloquentRepository
{
    public function __construct(
        private readonly WaitlistEntry $model,
    ) {}

    public function create(array $attributes): WaitlistEntry
    {
        return $this->model->newQuery()->create($attributes);
    }

    public function update(WaitlistEntry $entry, array $attributes): WaitlistEntry
    {
        $entry->fill($attributes)->save();

        return $entry->refresh();
    }

    public function nextWaitingForUpdate(int $classSessionId): ?WaitlistEntry
    {
        return $this->model->newQuery()->with('user')->where('class_session_id', $classSessionId)
            ->where('status', WaitlistEntryStatusEnum::WAITING->value)->inQueueOrder()->lockForUpdate()->first();
    }

    public function find(int $id, bool $lockForUpdate = false): ?WaitlistEntry
    {
        return $this->model->newQuery()
            ->when($lockForUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->find($id);
    }

    public function findForUser(int $userId, int $id): ?WaitlistEntry
    {
        return $this->model->newQuery()
            ->with(['classSession.class.category', 'pendingOffer'])
            ->where('user_id', $userId)
            ->find($id);
    }

    public function findForSession(int $classSessionId, int $id, bool $lockForUpdate = false): ?WaitlistEntry
    {
        return $this->model->newQuery()
            ->where('class_session_id', $classSessionId)
            ->when($lockForUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->find($id);
    }

    public function findLiveForUserAndSession(int $userId, int $classSessionId): ?WaitlistEntry
    {
        return $this->model->newQuery()
            ->live()
            ->where('user_id', $userId)
            ->where('class_session_id', $classSessionId)
            ->first();
    }

    /**
     * One user's live entries across several sessions, keyed by class_session_id.
     *
     * @param  list<int>  $classSessionIds
     *
     * @return Collection<int, WaitlistEntry>
     */
    public function liveForUserInSessions(int $userId, array $classSessionIds): Collection
    {
        if ($classSessionIds === []) {
            return new Collection;
        }

        return $this->model->newQuery()
            ->with('pendingOffer')
            ->live()
            ->where('user_id', $userId)
            ->whereIn('class_session_id', $classSessionIds)
            ->get()
            ->keyBy(fn (WaitlistEntry $entry): int => (int) $entry->class_session_id);
    }

    /**
     * The user's live entries whose session overlaps $session in time (same date, half-open
     * ranges: a class ending exactly when another starts does not overlap). Oldest session first.
     *
     * @return Collection<int, WaitlistEntry>
     */
    public function liveOverlappingForUser(int $userId, ClassSession $session): Collection
    {
        return $this->model->newQuery()
            ->with('classSession.class')
            ->live()
            ->where('user_id', $userId)
            ->where('class_session_id', '!=', $session->id)
            ->whereHas('classSession', function (Builder $query) use ($session): void {
                $query->whereDate('date', $session->date->format('Y-m-d'))
                    ->where('start_time', '<', $session->end_time)
                    ->where('end_time', '>', $session->start_time);
            })
            ->orderBy('class_session_id')
            ->get();
    }

    /**
     * All of the user's live entries with their session and class, for conflict checks over a page of sessions.
     *
     * @return Collection<int, WaitlistEntry>
     */
    public function liveWithSessionsForUser(int $userId): Collection
    {
        return $this->model->newQuery()
            ->with('classSession.class')
            ->live()
            ->where('user_id', $userId)
            ->get();
    }

    public function countLiveForSession(int $classSessionId): int
    {
        return $this->model->newQuery()->live()->where('class_session_id', $classSessionId)->count();
    }

    public function countLiveForUser(int $userId): int
    {
        return $this->model->newQuery()->live()->where('user_id', $userId)->count();
    }

    public function activeCountForUser(int $userId): int
    {
        return $this->countLiveForUser($userId);
    }

    /**
     * Live entries of a session in queue order.
     *
     * @return Collection<int, WaitlistEntry>
     */
    public function liveForSession(int $classSessionId, bool $lockForUpdate = false): Collection
    {
        return $this->model->newQuery()
            ->with('user')
            ->live()
            ->where('class_session_id', $classSessionId)
            ->inQueueOrder()
            ->when($lockForUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->get();
    }

    /**
     * 1-based place in the queue: live entries of the same session that joined earlier, plus one.
     */
    public function positionOf(WaitlistEntry $entry): int
    {
        $ahead = $this->model->newQuery()
            ->live()
            ->where('class_session_id', $entry->class_session_id)
            ->where(function (Builder $query) use ($entry): void {
                $query->where('joined_at', '<', $entry->joined_at)
                    ->orWhere(function (Builder $query) use ($entry): void {
                        $query->where('joined_at', $entry->joined_at)->where('id', '<', $entry->id);
                    });
            })
            ->count();

        return $ahead + 1;
    }

    public function paginateForUser(int $userId, bool $live, int $perPage, array $filters = []): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with(['classSession.class.category', 'classSession.class.instructor', 'pendingOffer'])
            ->where('user_id', $userId)
            ->when(
                $live,
                fn (Builder $query) => $query->live()->inQueueOrder(),
                fn (Builder $query) => $query->closed()->orderByDesc('resolved_at')->orderByDesc('id'),
            )
            ->when($filters['status'] ?? null, fn (Builder $query, array $status) => $query->whereIn('status', $status))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereHas('classSession', fn (Builder $session) => $session->whereDate('date', '>=', $date)))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereHas('classSession', fn (Builder $session) => $session->whereDate('date', '<=', $date)))
            ->when($filters['class_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('classSession', fn (Builder $session) => $session->where('class_id', $id)))
            ->when($filters['category_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('classSession.class', fn (Builder $class) => $class->where('class_category_id', $id)))
            ->when(array_key_exists('has_offer', $filters), fn (Builder $query) => $filters['has_offer'] ? $query->whereHas('pendingOffer') : $query->whereDoesntHave('pendingOffer'))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->whereHas('classSession.class', function (Builder $class) use ($search): void {
                    $class->where('title->en', 'like', "%{$search}%")
                        ->orWhere('title->ar', 'like', "%{$search}%")
                        ->orWhereHas('instructor', fn (Builder $instructor) => $instructor->where('name->en', 'like', "%{$search}%")->orWhere('name->ar', 'like', "%{$search}%"))
                        ->orWhereHas('category', fn (Builder $category) => $category->where('name->en', 'like', "%{$search}%")->orWhere('name->ar', 'like', "%{$search}%"));
                });
            })
            ->paginate($perPage);
    }

    /** @param list<int> $sessionIds @return Collection<int, WaitlistEntry> */
    public function liveForSessions(array $sessionIds): Collection
    {
        if ($sessionIds === []) {
            return new Collection;
        }

        return $this->model->newQuery()->live()->whereIn('class_session_id', $sessionIds)->inQueueOrder()->get();
    }

    /**
     * @param  list<int>  $ids
     */
    public function close(array $ids, WaitlistEntryStatusEnum $status, CarbonInterface $at, array $extra = []): int
    {
        if ($ids === []) {
            return 0;
        }

        return $this->model->newQuery()
            ->whereIn('id', $ids)
            ->whereIn('status', WaitlistEntryStatusEnum::liveValues())
            ->update(['status' => $status->value, 'resolved_at' => $at, 'updated_at' => $at] + $extra);
    }

    /**
     * Ids of sessions that still have live entries but can no longer be waited for: the class
     * started, or the session (or its class) was cancelled, deactivated or deleted.
     *
     * @return list<int>
     */
    public function sessionIdsToSweep(CarbonInterface $studioNow): array
    {
        $date = $studioNow->format('Y-m-d');
        $time = $studioNow->format('H:i:s');

        return $this->model->newQuery()
            ->live()
            ->join('class_sessions', 'class_sessions.id', '=', 'waitlist_entries.class_session_id')
            ->leftJoin('classes', 'classes.id', '=', 'class_sessions.class_id')
            ->where(function ($query) use ($date, $time): void {
                $query->where('class_sessions.date', '<', $date)
                    ->orWhere(fn ($query) => $query->where('class_sessions.date', $date)->where('class_sessions.start_time', '<=', $time))
                    ->orWhere('class_sessions.status', '!=', ClassSessionStatusEnum::SCHEDULED->value)
                    ->orWhereNotNull('class_sessions.deleted_at')
                    ->orWhereNull('classes.id')
                    ->orWhereNotNull('classes.deleted_at')
                    ->orWhere('classes.status', '!=', ClassStatusEnum::ACTIVE->value);
            })
            ->distinct()
            ->pluck('waitlist_entries.class_session_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Live entries whose client account was deleted or deactivated, grouped by session.
     *
     * @return array<int, list<int>> class_session_id => entry ids
     */
    public function liveIdsOfClosedAccountsBySession(): array
    {
        $grouped = [];

        $this->model->newQuery()
            ->live()
            ->join('users', 'users.id', '=', 'waitlist_entries.user_id')
            ->where(function ($query): void {
                $query->whereNotNull('users.deleted_at')
                    ->orWhere('users.status', UserStatusEnum::DEACTIVATED->value);
            })
            ->get(['waitlist_entries.id', 'waitlist_entries.class_session_id'])
            ->each(function ($row) use (&$grouped): void {
                $grouped[(int) $row->class_session_id][] = (int) $row->id;
            });

        return $grouped;
    }

    /**
     * @param  list<int>  $classSessionIds
     *
     * @return array<int, int> class_session_id => live entry count
     */
    public function liveCountsForSessions(array $classSessionIds): array
    {
        if ($classSessionIds === []) {
            return [];
        }

        return $this->model->newQuery()
            ->live()
            ->whereIn('class_session_id', $classSessionIds)
            ->selectRaw('class_session_id, COUNT(*) AS aggregate')
            ->groupBy('class_session_id')
            ->pluck('aggregate', 'class_session_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }
}
