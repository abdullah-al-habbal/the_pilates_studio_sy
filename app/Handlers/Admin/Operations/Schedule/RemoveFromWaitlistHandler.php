<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\RemoveFromWaitlistCommand;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;

final readonly class RemoveFromWaitlistHandler
{
    public function __construct(
        private WaitlistService $waitlist,
    ) {}

    public function handle(RemoveFromWaitlistCommand $command): WaitlistEntry
    {
        return $this->waitlist->removeByAdmin(
            $command->sessionId,
            $command->entryId,
            User::query()->findOrFail($command->adminId),
        );
    }
}
