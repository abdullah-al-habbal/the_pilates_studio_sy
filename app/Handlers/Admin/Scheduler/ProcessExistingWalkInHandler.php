<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Scheduler;

use App\Commands\Admin\Scheduler\ProcessExistingWalkInCommand;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\BookingSession\BookingSessionService;
use App\Services\ClassSession\ClassSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ProcessExistingWalkInHandler
{
    public function __construct(
        private BookingSessionService $bookingSessionService,
        private ClassSessionEloquentRepository $classSessionRepo,
        private ClassSessionService $classSessionService,
    ) {}

    public function handle(ProcessExistingWalkInCommand $command): array
    {
        $added = 0;
        $messages = [];
        $errors = [];

        DB::transaction(function () use ($command, &$added, &$messages, &$errors): void {
            $session = $this->classSessionRepo->findOrFailForUpdate($command->sessionId);

            $this->classSessionService->assertAcceptsWalkIns($session, count($command->userIds));

            $adminId = (int) auth()->id();
            foreach ($command->userIds as $userId) {
                try {
                    $this->bookingSessionService->oneTimeAttend((int) $userId, $command->sessionId, $adminId);
                    $added++;
                    $messages[] = "User #{$userId} added successfully.";
                } catch (ValidationException $e) {
                    $errors[] = array_values($e->errors())[0][0] ?? $e->getMessage();
                } catch (\Throwable $e) {
                    $errors[] = $e->getMessage();
                }
            }
        });

        return compact('added', 'messages', 'errors');
    }
}
