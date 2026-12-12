<?php

// filePath: app/Repositories/Eloquent/ClassSession/ClassSessionEloquentRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent\ClassSession;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Models\ClassSession;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ClassSessionEloquentRepository
{
    public function __construct(
        private readonly ClassSession $model,
    ) {}

    public function getSessionsBetween(string $startDate, string $endDate): Collection
    {
        $query = $this->model->newQuery()
            ->with(['class.instructor', 'class.category'])
            ->whereHas('class', fn (Builder $query) => $query->where('status', ClassStatusEnum::ACTIVE->value))
            ->whereBetween('date', [$startDate, $endDate])
            ->where('status', ClassSessionStatusEnum::SCHEDULED->value)
            ->orderBy('date')
            ->orderBy('start_time');

        Log::info('Schedule query:', [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings(),
            'start' => $startDate,
            'end' => $endDate,
        ]);

        return $query->get();
    }

    public function queryUpcomingSessions(
        ?string $date,
        ?string $dateAfter,
        ?string $dateBefore,
        ?string $startAfter,
        ?int $classId,
        int $perPage,
    ): LengthAwarePaginator {
        return $this->model->newQuery()
            ->with(['class.instructor', 'class.primaryImage', 'class.category'])
            ->whereHas('class', fn (Builder $query) => $query->where('status', ClassStatusEnum::ACTIVE->value))
            ->when($date, fn ($q) => $q->whereDate('date', $date))
            ->when($dateAfter, fn ($q) => $q->whereDate('date', '>=', $dateAfter))
            ->when($dateBefore, fn ($q) => $q->whereDate('date', '<=', $dateBefore))
            ->when($startAfter, fn ($q, $time) => $q->where('start_time', '>=', $time))
            ->when($classId, fn ($q, $id) => $q->where('class_id', $id))
            ->when(
                $date === null && $dateAfter === null && $dateBefore === null,
                fn ($q) => $q->whereDate('date', '>=', now()->toDateString()),
            )
            ->where('status', ClassSessionStatusEnum::SCHEDULED->value)
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate($perPage);
    }

    public function getSchedulerQuery(): Builder
    {
        return $this->model->newQuery()
            ->with(['class.instructor', 'class.category', 'bookingSessions'])
            ->latest('date');
    }

    public function findById(int $id): ?ClassSession
    {
        return $this->model->newQuery()
            ->with([
                'class.instructor',
                'class.category',
                'class.primaryImage',
            ])
            ->whereHas('class', fn (Builder $query) => $query->where('status', ClassStatusEnum::ACTIVE->value))
            ->find($id);
    }

    public function getSessionsByDate($date): Collection
    {
        return $this->model->newQuery()
            ->whereDate('date', $date)
            ->where('status', 'scheduled')
            ->with([
                'class.instructor',
                'class.category',
                'bookingSessions.booking.user.bookings' => fn ($q) => $q->where('status', 'active')->where('remaining_credits', '>', 0),
            ])
            ->orderBy('start_time')
            ->get();
    }

    public function findOrFailForUpdate(int $id): ClassSession
    {
        return $this->model->newQuery()->lockForUpdate()->findOrFail($id);
    }

    public function paginateDailySessions(string $date, int $perPage, int $page, ?int $instructorId = null, ?int $categoryId = null): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with([
                'class.instructor',
                'class.category',
                'bookingSessions',
            ])
            ->withCount(['waitlistEntries as waitlist_count' => fn ($query) => $query->live()])
            ->withExists(['waitlistVacancies as has_urgent_vacancy' => fn ($query) => $query->open()
                ->where('mode', WaitlistVacancyModeEnum::URGENT->value)])
            ->when($instructorId, fn ($q, $id) => $q->whereHas('class', fn ($q) => $q->where('instructor_id', $id)))
            ->when($categoryId, fn ($q, $id) => $q->whereHas('class', fn ($q) => $q->where('class_category_id', $id)))
            ->whereDate('date', $date)
            ->where('status', 'scheduled')
            ->whereHas('class', fn (Builder $query) => $query->where('status', ClassStatusEnum::ACTIVE->value))
            ->orderBy('start_time')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function findWithDetails(int $id): ClassSession
    {
        return $this->model->newQuery()
            ->with([
                'class.instructor',
                'class.category',
                'bookingSessions.booking.user',
            ])->findOrFail($id);
    }

    public function countReserved(int $id): int
    {
        return $this->model->newQuery()
            ->findOrFail($id)
            ->bookingSessions()
            ->where('status', BookingSessionStatusEnum::RESERVED->value)
            ->count();
    }

    public function findForUpdate(int $id): ?ClassSession
    {
        return $this->model->newQuery()->lockForUpdate()->find($id);
    }

    /** Reads a session even when it is soft-deleted, with its class (also soft-deleted). */
    public function findWithTrashed(int $id): ?ClassSession
    {
        return $this->model->newQuery()->withTrashed()
            ->with(['class' => fn ($query) => $query->withTrashed()])
            ->find($id);
    }

    /** Locks a session even when it is soft-deleted (waitlist close-out of deleted sessions). */
    public function findWithTrashedForUpdate(int $id): ?ClassSession
    {
        return $this->model->newQuery()->withTrashed()->with('class')->lockForUpdate()->find($id);
    }

    public function countUpcomingFullSessions(): int
    {
        $now = now();

        return $this->model->newQuery()
            ->whereHas('class', fn (Builder $query) => $query->where('status', ClassStatusEnum::ACTIVE->value))
            ->where(function ($query) use ($now) {
                $query->whereDate('date', '>', $now->toDateString())
                    ->orWhere(function ($q) use ($now) {
                        $q->whereDate('date', '=', $now->toDateString())
                            ->whereTime('start_time', '>', $now->toTimeString());
                    });
            })
            ->whereHas(
                'bookingSessions',
                fn ($query) => $query->where('status', BookingSessionStatusEnum::RESERVED->value),
                '>=',
                DB::raw('class_sessions.total_spots'),
            )
            ->count();
    }

    public function getScheduledDatesInMonth(int $year, int $month): array
    {
        return $this->model->newQuery()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->where('status', 'scheduled')
            ->whereHas('class', fn (Builder $query) => $query->where('status', ClassStatusEnum::ACTIVE->value))
            ->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
            ->unique()
            ->values()
            ->toArray();
    }

    public function getAvailableSpots(int $id): int
    {
        $session = $this->model->newQuery()->with('class')->find($id);
        if (! $session) {
            return 0;
        }

        if (! ($session->class?->isActive() ?? false) || ! $session->isScheduled()) {
            return 0;
        }

        $capacity = (int) ($session->total_spots ?? 0);

        if ($capacity <= 0) {
            return 0;
        }

        $reserved = $session->bookingSessions()
            ->where('status', BookingSessionStatusEnum::RESERVED->value)
            ->count();

        return max(0, $capacity - $reserved);
    }

    public function updateCapacity(int $id, int $capacity): bool
    {
        return (bool) $this->model->newQuery()
            ->where('id', $id)
            ->update(['total_spots' => $capacity]);
    }

    public function getFutureScheduledSessions(int $classId, bool $lockForUpdate = false): Collection
    {
        return $this->model->newQuery()
            ->with(['bookingSessions'])
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->where('class_id', $classId)
            ->where('date', '>=', now()->toDateString())
            ->where('status', 'scheduled')
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();
    }

    public function bulkUpdateCapacity(array $sessionIds, int $capacity): int
    {
        return $this->model->newQuery()
            ->whereIn('id', $sessionIds)
            ->update(['total_spots' => $capacity]);
    }
}
