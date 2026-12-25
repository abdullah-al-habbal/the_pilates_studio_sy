<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations\Schedule;

final readonly class AddWalkInsCommand
{
    /** @param list<int> $userIds */
    public function __construct(
        public int $sessionId,
        public array $userIds,
        public int $adminId,
    ) {}
}
