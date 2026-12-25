<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations\Schedule;

final readonly class AddToWaitlistCommand
{
    public function __construct(
        public int $sessionId,
        public int $userId,
        public int $adminId,
        public ?int $replaceEntryId = null,
    ) {}
}
