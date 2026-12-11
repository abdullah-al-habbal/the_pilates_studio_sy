<?php

declare(strict_types=1);

namespace App\Handlers;

use App\Commands\ApplyCapacityToFutureSessionsCommand;
use App\Enums\BookingSessionStatusEnum;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Models\Classes;
use App\Repositories\Eloquent\Classes\ClassesEloquentRepository;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class ApplyCapacityToFutureSessionsHandler
{
    public function __construct(
        private ClassSessionEloquentRepository $repository,
        private ClassesEloquentRepository $classesRepository,
        private WaitlistService $waitlist,
    ) {}

    /**
     * @return array{affected: int, sessions: array}
     *
     * @throws ValidationException
     */
    public function handle(ApplyCapacityToFutureSessionsCommand $command): array
    {
        $class = Classes::findOrFail($command->classId);
        $previousCapacity = (int) $class->total_spots;
        $newCapacity = $command->capacity;

        // Check and update under the session row locks, in one transaction: a check made outside
        // it can be overtaken by a reservation before the update lands.
        $futureSessions = DB::transaction(function () use ($command, $newCapacity) {
            $futureSessions = $this->repository->getFutureScheduledSessions($command->classId, lockForUpdate: true);

            if ($futureSessions->isEmpty()) {
                throw ValidationException::withMessages([
                    'capacity' => 'No future scheduled sessions found for this class.',
                ]);
            }

            $failures = [];

            foreach ($futureSessions as $session) {
                $reserved = $session->bookingSessions
                    ->where('status', BookingSessionStatusEnum::RESERVED)
                    ->count();

                if ($reserved > $newCapacity) {
                    $failures[] = "Session on {$session->date->format('M j, Y')} at " . Carbon::parse($session->start_time)->format('g:i A') . " has {$reserved} reserved booking(s), which exceeds the new capacity of {$newCapacity}.";
                }
            }

            if ($failures !== []) {
                throw ValidationException::withMessages([
                    'capacity' => implode(' ', $failures),
                ]);
            }

            $this->classesRepository->updateClassCapacity($command->classId, $newCapacity);
            $this->repository->bulkUpdateCapacity($futureSessions->pluck('id')->toArray(), $newCapacity);

            foreach ($futureSessions as $session) {
                $oldCapacity = (int) $session->total_spots;
                $session->total_spots = $newCapacity;

                if ($newCapacity > $oldCapacity) {
                    $this->waitlist->onSeatsFreed($session, $newCapacity - $oldCapacity, WaitlistVacancySourceEnum::CAPACITY_RAISE);
                } elseif ($newCapacity < $oldCapacity) {
                    $this->waitlist->reconcileVacanciesWithCapacity($session);
                }
            }

            return $futureSessions;
        });

        $sessionIds = $futureSessions->pluck('id')->toArray();

        Log::info('[Capacity:Class]', [
            'class_id' => $command->classId,
            'previous_capacity' => $previousCapacity,
            'new_capacity' => $newCapacity,
            'capacity_change' => $newCapacity - $previousCapacity,
            'affected_sessions' => count($sessionIds),
            'affected_session_ids' => $sessionIds,
            'admin_id' => Auth::id(),
            'reason' => $command->reason,
        ]);

        return [
            'affected' => count($sessionIds),
            'sessions' => $futureSessions->map(fn ($s) => [
                'id' => $s->id,
                'date' => $s->date->format('M j, Y'),
                'time' => Carbon::parse($s->start_time)->format('g:i A'),
            ])->toArray(),
        ];
    }
}
