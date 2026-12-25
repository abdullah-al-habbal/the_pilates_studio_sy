<?php

// filePath: app/Services/ClassSession/ClassSessionService.php

declare(strict_types=1);

namespace App\Services\ClassSession;

use App\Enums\BookingSessionStatusEnum;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\BookingSession\BookingSessionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class ClassSessionService
{
    public function __construct(
        private readonly ClassSessionEloquentRepository $repository,
    ) {}

    public function getSessionsForWeek(string $startDate, string $endDate): Collection
    {
        return $this->repository->getSessionsBetween($startDate, $endDate);
    }

    public function querySessions(
        ?string $date = null,
        ?string $dateAfter = null,
        ?string $dateBefore = null,
        ?string $startAfter = null,
        ?int $classId = null,
        int $perPage = 20,
    ): LengthAwarePaginator {
        return $this->repository->queryUpcomingSessions(
            date: $date,
            dateAfter: $dateAfter,
            dateBefore: $dateBefore,
            startAfter: $startAfter,
            classId: $classId,
            perPage: $perPage,
        );
    }

    public function reserve(int $bookingId, int $classSessionId): BookingSession
    {
        return app(BookingSessionService::class)->reserve($bookingId, $classSessionId);
    }

    public function listUpcomingSessions(int $perPage = 20): LengthAwarePaginator
    {
        return $this->repository->queryUpcomingSessions(
            date: null,
            dateAfter: null,
            dateBefore: null,
            startAfter: null,
            classId: null,
            perPage: $perPage,
        );
    }

    public function find(int $id, bool $lockForUpdate = false): ClassSession
    {
        $session = $lockForUpdate
            ? $this->repository->findForUpdate($id)
            : $this->repository->findById($id);

        if (! $session) {
            throw new ModelNotFoundException("Class session with ID {$id} not found.");
        }

        return $session;
    }

    public function hasAvailableSpots(int $id): bool
    {
        return $this->repository->getAvailableSpots($id) > 0;
    }

    public function getAvailableSpots(int $id): int
    {
        return $this->repository->getAvailableSpots($id);
    }

    /**
     * A walk-in is still a booking: it follows the same class and session lifecycle as
     * a customer booking, and cannot bypass a closed session or an inactive class.
     *
     * Call this after the class session row is locked so the capacity count cannot race.
     *
     * @throws ValidationException
     */
    public function assertAcceptsWalkIns(ClassSession $session, int $requested = 1): void
    {
        if (! $session->isScheduled()) {
            throw ValidationException::withMessages([
                'session' => __('dashboard.operations_ui.schedule.errors.session_not_scheduled'),
            ]);
        }

        if (! ($session->class?->isActive() ?? false)) {
            throw ValidationException::withMessages([
                'session' => __('dashboard.operations_ui.schedule.errors.class_inactive'),
            ]);
        }

        $capacity = (int) ($session->total_spots ?? 0);

        if ($capacity <= 0) {
            throw ValidationException::withMessages([
                'session' => __('dashboard.operations_ui.schedule.errors.no_capacity'),
            ]);
        }

        $reserved = $session->bookingSessions()
            ->where('status', BookingSessionStatusEnum::RESERVED->value)
            ->count();
        $available = max(0, $capacity - $reserved);

        if ($requested > $available) {
            throw ValidationException::withMessages([
                'user_ids' => __('dashboard.operations_ui.schedule.errors.not_enough_spots', [
                    'available' => $available,
                    'requested' => $requested,
                ]),
            ]);
        }
    }

    public function countUpcomingFullSessions(): int
    {
        return $this->repository->countUpcomingFullSessions();
    }
}
