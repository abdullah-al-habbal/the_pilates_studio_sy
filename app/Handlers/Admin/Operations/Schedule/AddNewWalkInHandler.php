<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AddNewWalkInCommand;
use App\Handlers\Admin\Operations\CreateClientHandler;
use App\Models\User;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\BookingSession\BookingSessionService;
use App\Services\ClassSession\ClassSessionService;
use Illuminate\Support\Facades\DB;

final readonly class AddNewWalkInHandler
{
    public function __construct(
        private CreateClientHandler $clients,
        private BookingSessionService $seats,
        private ClassSessionEloquentRepository $sessions,
        private ClassSessionService $classSessions,
    ) {}

    public function handle(AddNewWalkInCommand $command): User
    {
        return DB::transaction(function () use ($command): User {
            $this->classSessions->assertAcceptsWalkIns($this->sessions->findOrFailForUpdate($command->sessionId));
            $client = $this->clients->handle($command->fullname, $command->phoneNumber, $command->email, $command->dateOfBirth, $command->password);
            $this->seats->oneTimeAttend($client->id, $command->sessionId, $command->adminId);

            return $client;
        });
    }
}
