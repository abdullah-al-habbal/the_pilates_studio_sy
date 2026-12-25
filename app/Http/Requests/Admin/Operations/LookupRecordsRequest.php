<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Records\Lookup;

final class LookupRecordsRequest extends ListPageRequest
{
    use NamesRecordsScreen;

    public function lookup(): Lookup
    {
        return $this->screen()->lookups()[(string) $this->route('lookup')] ?? abort(404);
    }
}
