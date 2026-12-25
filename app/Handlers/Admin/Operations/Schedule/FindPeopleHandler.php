<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Queries\Admin\Operations\Schedule\FindPeopleQuery;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Repositories\Eloquent\User\UserEloquentRepository;
use App\Services\Waitlist\WaitlistSettings;
use App\Support\Operations\DatabaseSearch;
use Illuminate\Pagination\LengthAwarePaginator;

/** Clients who can be added to a class: found by the database, a page at a time. */
final readonly class FindPeopleHandler
{
    public function __construct(
        private ClassSessionEloquentRepository $sessions,
        private UserEloquentRepository $users,
        private WaitlistSettings $settings,
    ) {}

    public function handle(FindPeopleQuery $query): LengthAwarePaginator
    {
        $this->sessions->findOrFail($query->sessionId);
        $people = $query->isForWaitlist
            ? $this->users->eligibleForWaitlist($query->sessionId, $this->settings->joinRequiresCredits(), $this->settings->maxActivePerUser())
            : $this->users->withoutSeat($query->sessionId);
        $people->whereKeyNot($query->except);
        DatabaseSearch::apply($people, ['fullname', 'phone_number'], $query->search);

        return $people->paginate($query->perPage, ['id', 'fullname', 'phone_number'], 'page', $query->page);
    }
}
