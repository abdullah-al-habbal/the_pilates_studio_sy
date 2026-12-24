<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Auth;

use App\Commands\Admin\Auth\UpdateProfileCommand;
use App\Repositories\Eloquent\User\UserEloquentRepository;
use App\Services\Log\LoggingService;

final readonly class UpdateProfileHandler
{
    public function __construct(
        private UserEloquentRepository $users,
        private LoggingService $logger,
    ) {}

    public function handle(UpdateProfileCommand $command): void
    {
        $changes = ['fullname' => $command->fullname, 'email' => $command->email];

        if ($command->newPassword !== null) {
            $changes['password'] = $command->newPassword;
        }

        // A new password also ends the account's other sessions (the auth.session middleware).
        $this->users->update($command->user, $changes);

        $this->logger->info('Admin profile updated', [
            'user_id' => $command->user->id,
            'password_changed' => $command->newPassword !== null,
        ]);
    }
}
