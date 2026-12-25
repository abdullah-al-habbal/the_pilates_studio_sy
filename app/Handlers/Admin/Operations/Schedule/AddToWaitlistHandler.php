<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AddToWaitlistCommand;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;

final readonly class AddToWaitlistHandler
{
    public function __construct(
        private WaitlistService $waitlist,
    ) {}

    public function handle(AddToWaitlistCommand $command): WaitlistEntry
    {
        return $this->waitlist->join(
            User::query()->findOrFail($command->userId),
            $command->sessionId,
            User::query()->findOrFail($command->adminId),
            $command->replaceEntryId,
        );
    }
}
