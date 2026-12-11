<?php

declare(strict_types=1);

namespace App\Commands\Waitlist;

final readonly class ListWaitlistsCommand
{
    /**
     * @param  'active'|'history'|'both'  $type
     */
    public function __construct(
        public int $userId,
        public string $type,
        public int $perPage,
        /** @var array<string, mixed> */
        public array $filters = [],
    ) {}
}
