<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;

final readonly class GetScheduledDaysHandler
{
    public function __construct(private ClassSessionEloquentRepository $repository) {}

    /** @return list<string> Y-m-d */
    public function handle(string $from, string $until): array
    {
        return $this->repository->scheduledDaysBetween($from, $until);
    }
}
