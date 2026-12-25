<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations\Schedule;

final readonly class RemoveFromWaitlistCommand
{
    public function __construct(
        public int $sessionId,
        public int $entryId,
        public int $adminId,
    ) {}
}
