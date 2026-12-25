<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AssignWaitlistSeatCommand;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistOfferService;

final readonly class AssignWaitlistSeatHandler
{
    public function __construct(private WaitlistOfferService $offers) {}

    public function handle(AssignWaitlistSeatCommand $command): WaitlistEntry
    {
        return $this->offers->assignByAdmin($command->sessionId, $command->entryId, User::query()->findOrFail($command->adminId));
    }
}
