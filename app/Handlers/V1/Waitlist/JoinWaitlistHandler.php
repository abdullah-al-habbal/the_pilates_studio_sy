<?php

declare(strict_types=1);

namespace App\Handlers\V1\Waitlist;

use App\Commands\Waitlist\JoinWaitlistCommand;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;

final readonly class JoinWaitlistHandler
{
    public function __construct(
        private WaitlistService $waitlist,
        private WaitlistEntryPresenter $presenter,
    ) {}

    public function handle(JoinWaitlistCommand $command): WaitlistEntry
    {
        $user = User::query()->findOrFail($command->userId);
        $admin = $command->addedByAdminId !== null ? User::query()->findOrFail($command->addedByAdminId) : null;

        $entry = $this->waitlist->join($user, $command->classSessionId, $admin, $command->replaceEntryId);

        return $this->presenter->prepare($this->waitlist->findForUser($user->id, $entry->id));
    }
}
