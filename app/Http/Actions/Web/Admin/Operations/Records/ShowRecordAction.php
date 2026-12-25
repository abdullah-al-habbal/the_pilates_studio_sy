<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Records;

use App\Http\Requests\Admin\Operations\RecordsRequest;
use App\Records\Action;
use App\Records\Field;
use App\Services\Records\RecordsService;
use App\Support\Uploads\UploadLimit;
use Illuminate\Http\JsonResponse;

/** Without an id: the empty form. With one: its details, its form and what can be done with it. */
final readonly class ShowRecordAction
{
    use RespondsToRecords;

    public function __construct(private RecordsService $records) {}

    public function __invoke(RecordsRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): JsonResponse {
            $screen = $request->screen();
            $id = $request->recordId();
            $record = $id === null ? null : $this->records->find($screen, $id);
            $editable = $record === null ? $screen->canCreate() : $screen->canEdit($record);
            $fields = $editable ? $screen->fields($record) : [];
            $data = [
                'fields' => array_map(fn (Field $field): array => $field->toArray(), $fields),
                'values' => $record === null || ! $editable ? null : (object) $screen->values($record),
                'title' => $screen->canCreate() ? $screen->text('add') : $screen->text('title'),
                'limits' => ['photo_bytes' => UploadLimit::imageBytes(), 'photo_megabytes' => UploadLimit::imageMegabytes()],
            ];

            if ($record !== null) {
                $card = $screen->card($record);
                $blocked = $screen->trashed($record) ? $screen->canForceDelete($record) : $screen->canDelete($record);
                $data = [
                    ...$data,
                    'id' => $record->getKey(),
                    'title' => $card['title'],
                    'image' => $card['image'] ?? null,
                    'version' => $screen->version($record),
                    'detail' => $screen->detail($record),
                    'actions' => array_map(fn (Action $action): array => $action->toArray(), $screen->allActions($record)),
                    'blocked' => is_string($blocked) ? $blocked : null,
                ];
            }

            return $this->success($data);
        });
    }
}
