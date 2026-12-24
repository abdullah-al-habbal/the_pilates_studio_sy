<?php

// app/Repositories/Eloquent/BookingSession/BookingSessionEloquentRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent\BookingSession;

use App\Enums\AttendanceStatusEnum;
use App\Enums\BookingSessionStatusEnum;
use App\Models\BookingSession;
use App\Services\Log\LoggingService;
use App\Support\Time\StudioTime;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BookingSessionEloquentRepository
{
    public function __construct(
        private readonly BookingSession $model,
        private readonly LoggingService $logger,
    ) {}

    public function listUserSessions(int $userId, array $filters = []): LengthAwarePaginator
    {
        return DB::transaction(function () use ($userId, $filters) {
            $this->logger->info('Fetching user booking sessions', ['user_id' => $userId]);

            $query = $this->baseUserSessionsQuery($userId)
                ->with(['classSession.class.category'])
                ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->latest();

            return $query->paginate($filters['per_page'] ?? 20);
        });
    }

    public function findByUser(int $userId, int $id): ?BookingSession
    {
        try {
            return DB::transaction(function () use ($userId, $id) {
                $this->logger->info('Finding booking session', ['user_id' => $userId, 'session_id' => $id]);

                return $this->baseUserSessionsQuery($userId)
                    ->find($id);
            });
        } catch (\Exception $e) {
            $this->logger->error('Booking session find failed', [
                'user_id' => $userId,
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function create(array $data): BookingSession
    {
        return DB::transaction(function () use ($data) {
            $this->logger->info('Creating booking session', $data);

            return $this->model->create($data);
        });
    }

    public function updateStatus(int $id, string $status): bool
    {
        return DB::transaction(function () use ($id, $status) {
            $this->logger->info('Updating booking session status', ['id' => $id, 'status' => $status]);

            return (bool) $this->model->where('id', $id)->update(['status' => $status]);
        });
    }

    public function existsForUserAndClassSession(int $userId, int $classSessionId): bool
    {
        return $this->model->query()
            ->where('status', BookingSessionStatusEnum::RESERVED->value)
            ->where('class_session_id', $classSessionId)
            ->whereHas('booking', fn ($q) => $q->where('user_id', $userId))
            ->exists();
    }

    public function reservedSessionIdsForUser(int $userId, array $classSessionIds): array
    {
        if ($classSessionIds === []) {
            return [];
        }

        return $this->model->query()
            ->where('status', BookingSessionStatusEnum::RESERVED->value)
            ->whereIn('class_session_id', $classSessionIds)
            ->whereHas('booking', fn ($q) => $q->where('user_id', $userId))
            ->distinct()
            ->pluck('class_session_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function setCancelledAt(int $id, ?int $cancelledByAdminId = null): bool
    {
        return (bool) $this->model->where('id', $id)->update([
            'cancelled_at' => now(),
            'cancelled_by_admin_id' => $cancelledByAdminId,
        ]);
    }

    public function find(int $id, bool $lockForUpdate = false): ?BookingSession
    {
        $query = $this->model->where('id', $id);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function getUpcomingSessionsForUser(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        $now = Carbon::now();

        $query = $this->baseUserSessionsQuery($userId)
            ->whereHas('classSession', fn ($q) => $this->upcomingCondition($q, $now))
            ->whereIn('status', ['reserved']);

        return $this->paginateWithEager($query, $perPage);
    }

    public function getPastSessionsForUser(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        $now = Carbon::now();

        $query = $this->baseUserSessionsQuery($userId)
            ->whereHas('classSession', fn ($q) => $this->pastCondition($q, $now));

        return $this->paginateWithEager($query, $perPage);
    }

    public function getSeparateBothSessionsForUser(int $userId, int $perPage = 20): array
    {
        return [
            'upcoming' => $this->getUpcomingSessionsForUser($userId, $perPage),
            'past' => $this->getPastSessionsForUser($userId, $perPage),
        ];
    }

    private function baseUserSessionsQuery(int $userId): Builder
    {
        return $this->model->query()
            ->whereHas('booking', fn ($q) => $q->where('user_id', $userId));
    }

    private function upcomingCondition(Builder $query, Carbon $now): void
    {
        $query->where(function ($sub) use ($now) {
            $sub->whereDate('date', '>', $now->toDateString())
                ->orWhere(function ($inner) use ($now) {
                    $inner->whereDate('date', '=', $now->toDateString())
                        ->whereTime('start_time', '>=', $now->toTimeString());
                });
        });
    }

    private function pastCondition(Builder $query, Carbon $now): void
    {
        $query->where(function ($sub) use ($now) {
            $sub->whereDate('date', '<', $now->toDateString())
                ->orWhere(function ($inner) use ($now) {
                    $inner->whereDate('date', '=', $now->toDateString())
                        ->whereTime('start_time', '<', $now->toTimeString());
                });
        });
    }

    private function paginateWithEager(Builder $query, int $perPage): LengthAwarePaginator
    {
        return $query
            ->with(['classSession.class.instructor', 'classSession.class.category', 'classSession.class.primaryImage'])
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Re-reserves a previously cancelled row for the same booking and class session.
     *
     * (booking_id, class_session_id) is unique, so a client who cancels and rebooks the same
     * class must reuse the cancelled row rather than insert a second one.
     */
    public function reviveCancelled(int $bookingId, int $classSessionId): ?BookingSession
    {
        $row = $this->model->newQuery()
            ->where('booking_id', $bookingId)
            ->where('class_session_id', $classSessionId)
            ->where('status', BookingSessionStatusEnum::CANCELLED->value)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            return null;
        }

        $row->update([
            'status' => BookingSessionStatusEnum::RESERVED->value,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'cancellation_type' => null,
            'cancelled_by_user_id' => null,
            'cancelled_by_admin_id' => null,
            'attended_at' => null,
        ]);

        return $row->refresh();
    }

    public function countReservedForBooking(int $bookingId): int
    {
        return $this->model
            ->where('booking_id', $bookingId)
            ->where('status', BookingSessionStatusEnum::RESERVED->value)
            ->count();
    }

    /**
     * Re-points the still-reserved sessions of one booking to another (freeze resume), so the
     * credits they hold follow the booking that now carries them. Returns rows moved.
     */
    public function moveReservedToBooking(int $fromBookingId, int $toBookingId): int
    {
        return $this->model
            ->where('booking_id', $fromBookingId)
            ->where('status', BookingSessionStatusEnum::RESERVED->value)
            ->update(['booking_id' => $toBookingId]);
    }

    /**
     * Cancels a reservation and records who did it and why, in a single write.
     * 0 = user initiated, 1 = admin override (see the booking_sessions migration).
     */
    public function markCancelled(int $id, int $actorId, ?int $adminId, int $cancellationType, ?string $reason = null): bool
    {
        return (bool) $this->model->where('id', $id)->update([
            'status' => BookingSessionStatusEnum::CANCELLED->value,
            'cancelled_at' => now(),
            'cancelled_by_user_id' => $actorId,
            'cancelled_by_admin_id' => $adminId,
            'cancellation_type' => $cancellationType,
            'cancellation_reason' => $reason,
        ]);
    }

    public function markAttended(int $id, ?int $updatedByAdminId = null): bool
    {
        return (bool) $this->model->where('id', $id)->update([
            'attendance_status' => AttendanceStatusEnum::ATTENDED,
            'attended_at' => now(),
            'attendance_updated_by' => $updatedByAdminId,
        ]);
    }

    public function markMissed(int $id, ?int $updatedByAdminId = null): bool
    {
        return (bool) $this->model->where('id', $id)->update([
            'attendance_status' => AttendanceStatusEnum::MISSED,
            'attended_at' => null,
            'attendance_updated_by' => $updatedByAdminId,
        ]);
    }

    /**
     * Reserved seats of the classes that ended in the last $days studio days, and how many of them are
     * recorded as attended. A seat nobody marked is stored as missed, so it counts as reserved only.
     *
     * @return array{attended: int, reserved: int}
     */
    public function recentAttendance(int $days): array
    {
        $seats = $this->model->query()
            ->where('status', BookingSessionStatusEnum::RESERVED)
            ->whereHas('classSession', fn (Builder $session) => $session
                ->ended()
                ->where('date', '>=', $this->firstDayOf($days)));

        return [
            'attended' => (clone $seats)->where('attendance_status', AttendanceStatusEnum::ATTENDED)->count(),
            'reserved' => $seats->count(),
        ];
    }

    /** First of the last $days studio days, today included. */
    private function firstDayOf(int $days): string
    {
        return StudioTime::now()->subDays($days - 1)->toDateString();
    }

    public function countMissed(): int
    {
        return $this->model->where('status', BookingSessionStatusEnum::RESERVED)
            ->where('attendance_status', AttendanceStatusEnum::MISSED)
            ->count();
    }

    /** Seats of classes that ended in the month without a recorded attendance: marked missed, or never marked. */
    public function countMissedForMonth(int $month, int $year): int
    {
        return $this->model->query()
            ->where('status', BookingSessionStatusEnum::RESERVED)
            ->where('attendance_status', AttendanceStatusEnum::MISSED)
            ->whereHas('classSession', fn (Builder $session) => $session
                ->ended()
                ->whereMonth('date', $month)
                ->whereYear('date', $year))
            ->count();
    }

    public function countCancelled(): int
    {
        return $this->model->where('status', BookingSessionStatusEnum::CANCELLED)->count();
    }

    public function getAttendanceTrend(int $days = 30): Collection
    {
        return $this->model->query()
            ->join('class_sessions', 'booking_sessions.class_session_id', '=', 'class_sessions.id')
            ->where('booking_sessions.attendance_status', AttendanceStatusEnum::ATTENDED)
            ->whereNull('class_sessions.deleted_at')
            ->where('class_sessions.date', '>=', $this->firstDayOf($days))
            ->selectRaw('class_sessions.date as date, COUNT(*) as count')
            ->groupBy('class_sessions.date')
            ->orderBy('class_sessions.date')
            ->get()
            ->pluck('count', 'date');
    }

    public function totalSessionsCount(): int
    {
        return $this->model->count();
    }

    public function getCancellationRateByUser(int $limit = 20): Collection
    {
        return DB::table('booking_sessions')
            ->join('bookings', 'booking_sessions.booking_id', '=', 'bookings.id')
            ->join('users', 'bookings.user_id', '=', 'users.id')
            ->where('booking_sessions.status', BookingSessionStatusEnum::CANCELLED->value)
            ->selectRaw('
                users.id,
                users.fullname,
                users.phone_number,
                COUNT(*) as cancellation_count,
                MAX(booking_sessions.cancelled_at) as last_cancelled_at
            ')
            ->groupBy('users.id', 'users.fullname', 'users.phone_number')
            ->orderByDesc('cancellation_count')
            ->limit($limit)
            ->get();
    }
}
