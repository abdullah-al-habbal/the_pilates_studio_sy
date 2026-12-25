<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Support\Facades\Gate;

final class ListPendingExpensesRequest extends ListPageRequest
{
    public function authorize(): bool
    {
        return Gate::allows('finance.approve-expenses');
    }
}
