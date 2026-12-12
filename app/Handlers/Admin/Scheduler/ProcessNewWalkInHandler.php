<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Scheduler;

use App\Commands\Admin\Scheduler\ProcessNewWalkInCommand;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\BookingSession\BookingSessionService;
use App\Services\ClassSession\ClassSessionService;
use Illuminate\Support\Facades\DB;

final readonly class ProcessNewWalkInHandler
{
    public function __construct(
        private BookingSessionService $bookingSessionService,
        private ClassSessionEloquentRepository $classSessionRepo,
        private ClassSessionService $classSessionService,
    ) {}

    public function handle(ProcessNewWalkInCommand $command): void
    {
        DB::transaction(function () use ($command): void {
            $session = $this->classSessionRepo->findOrFailForUpdate($command->sessionId);

            $this->classSessionService->assertAcceptsWalkIns($session);

            $user = $this->bookingSessionService->createWalkInUser([
                'fullname' => $command->fullname,
                'phone_number' => $command->phoneNumber,
                'email' => $command->email,
                'password' => $command->password,
            ]);

            $adminId = (int) auth()->id();
            $this->bookingSessionService->oneTimeAttend($user->id, $command->sessionId, $adminId);
        });
    }
}
