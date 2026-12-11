<?php

declare(strict_types=1);

namespace App\Handlers\V1\Waitlist;

use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;

final readonly class ShowWaitlistEntryHandler
{
    public function __construct(
        private WaitlistService $waitlist,
        private WaitlistEntryPresenter $presenter,
    ) {}

    public function handle(int $userId, int $entryId): WaitlistEntry
    {
        return $this->presenter->prepare($this->waitlist->findForUser($userId, $entryId));
    }
}
