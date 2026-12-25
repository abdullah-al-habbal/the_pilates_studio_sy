<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Foundation\Http\FormRequest;

/** Permission comes from the screen in the address; the subclasses add their rules. */
class RecordsRequest extends FormRequest
{
    use NamesRecordsScreen;

    public function rules(): array
    {
        return [];
    }

    public function recordId(): ?int
    {
        $id = $this->route('recordId');

        return $id === null ? null : (int) $id;
    }
}
