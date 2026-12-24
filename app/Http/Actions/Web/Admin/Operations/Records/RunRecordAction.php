<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Records;

use App\Http\Requests\Admin\Operations\RunRecordActionRequest;
use App\Services\Records\RecordsService;
use Illuminate\Http\JsonResponse;

/** An action on one record, or on the selected ones. */
final readonly class RunRecordAction
{
    use RespondsToRecords;

    public function __construct(private RecordsService $records) {}

    public function __invoke(RunRecordActionRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): JsonResponse {
            $screen = $request->screen();
            $data = $request->validated();
            $id = $request->recordId();

            if ($id !== null) {
                return $this->success(message: $this->records->run($screen, $id, $request->action(), $data, $request->user()));
            }

            $ids = array_map(intval(...), $data['ids']);
            unset($data['ids']);
            $result = $this->records->bulk($screen, $ids, $request->action(), $data, $request->user());
            $message = __('dashboard.operations_ui.records.bulk_result', ['done' => $result['done'], 'skipped' => $result['skipped']]);

            return $this->success($result, message: trim($message . ' ' . $result['reason']));
        });
    }
}
