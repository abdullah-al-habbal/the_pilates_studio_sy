<?php

declare(strict_types=1);

namespace App\Handlers\V1\Waitlist;

use App\Commands\Waitlist\LeaveWaitlistCommand;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;

final readonly class LeaveWaitlistHandler
{
    public function __construct(
        private WaitlistService $waitlist,
        private WaitlistEntryPresenter $presenter,
    ) {}

    public function handle(LeaveWaitlistCommand $command): WaitlistEntry
    {
        $user = User::query()->findOrFail($command->userId);
        $entry = $this->waitlist->leave($user, $command->entryId);

        return $this->presenter->prepare($this->waitlist->findForUser($user->id, $entry->id));
    }
}
