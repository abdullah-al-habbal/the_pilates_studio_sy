<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations\Schedule;

use App\Http\Requests\Admin\Operations\ListPageRequest;
use App\Queries\Admin\Operations\Schedule\FindPeopleQuery;

final class ListPeopleRequest extends ListPageRequest
{
    protected function filterRules(): array
    {
        return [
            'for' => ['required', 'string', 'in:walkin,waitlist'],
            // Ids already chosen: "4,7".
            'except' => ['nullable', 'string', 'max:4000', 'regex:/^\d{1,18}(,\d{1,18})*$/'],
        ];
    }

    public function toQuery(int $sessionId): FindPeopleQuery
    {
        return new FindPeopleQuery(
            sessionId: $sessionId,
            isForWaitlist: $this->validated('for') === 'waitlist',
            except: array_map(intval(...), array_filter(explode(',', (string) $this->validated('except')))),
            search: $this->search(),
            page: $this->page(),
            perPage: $this->perPage(),
        );
    }
}
