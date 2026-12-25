<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Services\Records\RecordsService;

/** One record (recordId) or the selected ones (ids). The action's own fields decide the rest. */
final class RunRecordActionRequest extends RecordsRequest
{
    public function rules(): array
    {
        $screen = $this->screen();
        $id = $this->recordId();
        $actions = $id === null ? $screen->bulkActions() : $screen->allActions(app(RecordsService::class)->find($screen, $id));
        $rules = $id === null ? ['ids' => ['required', 'array', 'max:' . ListPageRequest::MAX_PER_PAGE], 'ids.*' => ['integer', 'distinct']] : [];

        foreach ($actions as $action) {
            if ($action->key === $this->route('action')) {
                foreach ($action->fields as $field) {
                    $rules += $field->validation();
                }
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        return SaveRecordRequest::plainMessages();
    }

    public function action(): string
    {
        return (string) $this->route('action');
    }
}
