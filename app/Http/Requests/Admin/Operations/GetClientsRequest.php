<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\GetClientsCommand;

final class GetClientsRequest extends ListPageRequest
{
    protected function filterRules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:255'],
            'pagination' => ['nullable', 'string', 'in:offset,cursor'],
            'filter' => ['nullable', 'string', 'in:best_user,most_active_booking,best_seller,most_attended'],
        ];
    }

    public function toCommand(): GetClientsCommand
    {
        return new GetClientsCommand(
            search: $this->search(),
            page: $this->page(),
            cursor: $this->validated('cursor'),
            pagination: $this->validated('pagination'),
            filter: $this->validated('filter'),
            perPage: $this->perPage(),
        );
    }
}
