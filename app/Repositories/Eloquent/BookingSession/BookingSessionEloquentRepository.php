<?php

// app/Repositories/Eloquent/BookingSession/BookingSessionEloquentRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent\BookingSession;

use App\Enums\AttendanceStatusEnum;
use App\Enums\BookingSessionStatusEnum;
use App\Models\BookingSession;
use App\Services\Log\LoggingService;
use App\Support\Time\StudioTime;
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
        $query = $this->baseUserSessionsQuery($userId)
            ->whereHas('classSession', fn ($q) => $q->notStarted())
            ->whereIn('status', ['reserved']);

        return $this->paginateWithEager($query, $perPage);
    }

    public function getPastSessionsForUser(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->baseUserSessionsQuery($userId)
            ->whereHas('classSession', fn ($q) => $q->whereNot(fn ($q) => $q->notStarted()));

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
            'attendance_status' => AttendanceStatusEnum::MISSED,
            'attended_at' => null,
            'attendance_updated_by' => null,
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
            'cancellation_type' => null,
        ]);
    }

    public function markMissed(int $id, ?int $updatedByAdminId = null): bool
    {
        return (bool) $this->model->where('id', $id)->update([
            'attendance_status' => AttendanceStatusEnum::MISSED,
            'attended_at' => null,
            'attendance_updated_by' => $updatedByAdminId,
            'cancellation_type' => null,
        ]);
    }

    /** The seat stays reserved and its credit spent, but it is told apart from somebody who did not show up. */
    public function markLateCancelled(int $id, int $adminId): bool
    {
        return (bool) $this->model->where('id', $id)->update([
            'attendance_status' => AttendanceStatusEnum::MISSED,
            'attended_at' => null,
            'attendance_updated_by' => $adminId,
            'cancellation_type' => BookingSession::LATE_CANCELLATION,
        ]);
    }

    /** Seats on paid packages in classes that have not started. */
    public function countReservedAhead(): int
    {
        return $this->model->query()
            ->where('status', BookingSessionStatusEnum::RESERVED)
            ->whereHas('booking', fn (Builder $booking) => $booking->paid())
            ->whereHas('classSession', fn (Builder $session) => $session->notStarted())
            ->count();
    }

    /**
     * What is known about the reserved seats of the classes that ended in the last $days studio days.
     *
     * @return array{attended: int, missed: int, unmarked: int}
     */
    public function recentAttendance(int $days): array
    {
        $seats = fn (): Builder => $this->model->query()
            ->whereHas('classSession', fn (Builder $session) => $session->where('date', '>=', $this->firstDayOf($days)));

        return [
            'attended' => $seats()->attended()->count(),
            'missed' => $seats()->markedMissed()->count(),
            'unmarked' => $seats()->unmarked()->count(),
        ];
    }

    /** First of the last $days studio days, today included. */
    private function firstDayOf(int $days): string
    {
        return StudioTime::now()->subDays($days - 1)->toDateString();
    }

    /**
     * Seats of classes that ended in the month without a recorded attendance: marked missed, or never marked.
     * $untilDay stops at that day of the month, so that a month still running can be compared fairly.
     */
    public function countMissedForMonth(int $month, int $year, int $untilDay = 31): int
    {
        return $this->model->query()
            ->inEndedClass()
            ->where('attendance_status', AttendanceStatusEnum::MISSED)
            ->whereHas('classSession', fn (Builder $session) => $session
                ->whereMonth('date', $month)
                ->whereYear('date', $year)
                ->whereDay('date', '<=', $untilDay))
            ->count();
    }

    public function getAttendanceTrend(int $days = 30): Collection
    {
        return $this->model->query()
            ->attended()
            ->join('class_sessions', 'booking_sessions.class_session_id', '=', 'class_sessions.id')
            ->where('class_sessions.date', '>=', $this->firstDayOf($days))
            ->selectRaw('class_sessions.date as date, COUNT(*) as count')
            ->groupBy('class_sessions.date')
            ->orderBy('class_sessions.date')
            ->get()
            ->pluck('count', 'date');
    }
}
