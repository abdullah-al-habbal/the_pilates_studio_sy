<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Records;

use App\Http\Requests\Admin\Operations\ListRecordsRequest;
use App\Records\Action;
use App\Records\Screen;
use App\Services\Records\RecordsService;
use App\Support\Uploads\UploadLimit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/** One page of rows, plus everything the panel needs to draw the screen. */
final readonly class ListRecordsAction
{
    use RespondsToRecords;

    public function __construct(private RecordsService $records) {}

    public function __invoke(ListRecordsRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): JsonResponse {
            $screen = $request->screen();
            $chosen = array_map(strval(...), $request->validated('filters') ?? []);
            $page = $this->records->list(
                $screen,
                (string) $request->validated('search'),
                $chosen,
                $request->validated('sort'),
                (int) ($request->validated('page') ?? 1),
                (int) ($request->validated('per_page') ?? Screen::PER_PAGE),
            );

            return $this->success(
                data: array_map(fn (Model $record): array => $this->row($screen, $record), $page->items()),
                meta: [
                    'title' => $screen->text('title'),
                    'description' => $screen->text('description'),
                    'can_create' => $screen->canCreate(),
                    'add_label' => $screen->canCreate() ? $screen->text('add') : null,
                    'filters' => collect($screen->filters())->map(fn (array $filter, string $key): array => [
                        'key' => $key,
                        'label' => $filter['label'],
                        'type' => $filter['type'] ?? 'select',
                        'default' => (string) ($filter['default'] ?? ''),
                        'lookup' => $filter['lookup'] ?? null,
                        'selected' => isset($filter['lookup']) ? $screen->lookups()[$filter['lookup']]->find($chosen[$key] ?? null) : null,
                        'options' => collect($filter['options'])->map(fn (string $label, int|string $value): array => ['value' => (string) $value, 'label' => $label])->values(),
                    ])->values(),
                    'sorts' => collect($screen->sorts())->map(fn (array $sort, string $key): array => ['value' => $key, 'label' => $sort[0]])->values(),
                    'bulk' => array_map(fn (Action $action): array => $action->toArray(), $screen->bulkActions()),
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'page_sizes' => Screen::PAGE_SIZES,
                    'total_pages' => $page->lastPage(),
                    'found' => $page->total(),
                    'limits' => ['photo_bytes' => UploadLimit::imageBytes(), 'photo_megabytes' => UploadLimit::imageMegabytes()],
                ],
            );
        });
    }

    /** @return array<string, mixed> */
    private function row(Screen $screen, Model $record): array
    {
        $card = $screen->card($record);

        if ($screen->trashed($record)) {
            $card['badges'] = [[$screen->common('deleted'), 'danger'], ...($card['badges'] ?? [])];
        }

        return ['id' => $record->getKey(), 'can_edit' => $screen->canEdit($record), ...$card];
    }
}
