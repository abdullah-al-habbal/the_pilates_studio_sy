<?php

declare(strict_types=1);

namespace App\Queries\Admin\Operations\Schedule;

final readonly class FindPeopleQuery
{
    /** @param list<int> $except */
    public function __construct(
        public int $sessionId,
        public bool $isForWaitlist,
        public array $except,
        public string $search,
        public int $page,
        public int $perPage,
    ) {}
}
