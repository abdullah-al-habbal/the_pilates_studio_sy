<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Scheduler;

use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use Carbon\CarbonImmutable;

final readonly class GetSessionsDaysInMonthHandler
{
    public function __construct(
        private ClassSessionEloquentRepository $repository,
    ) {}

    /**
     * @return string[]
     */
    public function handle(int $year, int $month): array
    {
        $first = CarbonImmutable::create($year, $month);

        return $this->repository->scheduledDaysBetween($first->toDateString(), $first->endOfMonth()->toDateString());
    }
}
