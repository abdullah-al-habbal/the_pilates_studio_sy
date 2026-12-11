<?php

declare(strict_types=1);

namespace App\Actions\V1\Waitlist;

use App\Commands\Waitlist\ListWaitlistsCommand;
use App\Handlers\V1\Waitlist\ListWaitlistsHandler;
use App\Http\Requests\Api\V1\Waitlist\ListWaitlistsRequest;
use App\Http\Resources\Api\V1\ClassSessionResource;
use App\Http\Resources\Api\V1\WaitlistEntryCollection;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Throwable;

#[Group('Waitlist')]
final readonly class ListWaitlistsAction
{
    use WaitlistActionResponses;

    public function __construct(
        private ListWaitlistsHandler $handler,
    ) {}

    #[Endpoint('List my waitlists', description: 'Profile section. type=active (waiting or offered), history (closed, with the reason), or both.')]
    public function __invoke(ListWaitlistsRequest $request): JsonResponse
    {
        try {
            $pages = $this->handler->handle(new ListWaitlistsCommand(
                userId: (int) $request->user()->id,
                type: $request->getType(),
                perPage: $request->getPerPage(),
                filters: $request->getFilters(),
            ));

            ClassSessionResource::preloadWaitlist(collect($pages)
                ->flatMap(fn (LengthAwarePaginator $page): array => $page->items())
                ->map(fn ($entry) => $entry->classSession)
                ->filter()
                ->unique('id')
                ->values());

            $data = [];

            foreach ($pages as $key => $page) {
                $data[$key] = [
                    'items' => (new WaitlistEntryCollection($page))->toArray($request),
                    'meta' => $this->pageMeta($page),
                ];
            }

            return $this->success($data);
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'list', ['user_id' => $request->user()->id]);
        }
    }

    private function pageMeta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
