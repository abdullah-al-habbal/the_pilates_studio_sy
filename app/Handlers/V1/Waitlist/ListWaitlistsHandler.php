<?php

declare(strict_types=1);

namespace App\Handlers\V1\Waitlist;

use App\Commands\Waitlist\ListWaitlistsCommand;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListWaitlistsHandler
{
    public function __construct(
        private WaitlistService $waitlist,
        private WaitlistEntryPresenter $presenter,
    ) {}

    /**
     * @return array{active?: LengthAwarePaginator, history?: LengthAwarePaginator}
     */
    public function handle(ListWaitlistsCommand $command): array
    {
        $result = [];

        if ($command->type !== 'history') {
            $result['active'] = $this->presenter->prepareAll(
                $this->waitlist->paginateForUser($command->userId, live: true, perPage: $command->perPage, filters: $command->filters),
            );
        }

        if ($command->type !== 'active') {
            $result['history'] = $this->presenter->prepareAll(
                $this->waitlist->paginateForUser($command->userId, live: false, perPage: $command->perPage, filters: $command->filters),
            );
        }

        return $result;
    }
}
