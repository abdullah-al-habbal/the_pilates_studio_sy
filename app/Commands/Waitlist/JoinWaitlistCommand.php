<?php

declare(strict_types=1);

namespace App\Commands\Waitlist;

final readonly class JoinWaitlistCommand
{
    public function __construct(
        public int $userId,
        public int $classSessionId,
        public ?int $addedByAdminId = null,
        public ?int $replaceEntryId = null,
    ) {}
}
