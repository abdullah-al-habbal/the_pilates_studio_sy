<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Records;

use App\Http\Requests\Admin\Operations\SaveRecordRequest;
use App\Services\Records\RecordsService;
use Illuminate\Http\JsonResponse;

final readonly class SaveRecordAction
{
    use RespondsToRecords;

    public function __construct(private RecordsService $records) {}

    public function __invoke(SaveRecordRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): JsonResponse {
            $id = $request->recordId();
            $record = $this->records->save($request->screen(), $id, $request->formData(), $request->validated('version'), $request->user());
            $message = __('dashboard.operations_ui.records.saved_message');

            return $this->success(['id' => $record->getKey()], message: $message, status: $id === null ? 201 : 200);
        });
    }
}
