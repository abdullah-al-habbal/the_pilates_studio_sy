<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\GetDailySessionsHandler;
use App\Http\Requests\Admin\Operations\Schedule\ListDailySessionsRequest;
use App\Http\Resources\Admin\Operations\Schedule\DailySessionResource;
use Illuminate\Http\JsonResponse;

/** The classes of one day. Without a day it is today on the studio clock, and the answer says which day that is. */
final readonly class ListDailySessionsAction
{
    use RespondsToSchedule;

    public function __construct(private GetDailySessionsHandler $handler) {}

    public function __invoke(ListDailySessionsRequest $request): JsonResponse
    {
        $query = $request->toQuery();

        return $this->answer('list', ['date' => $query->date], function () use ($request, $query): JsonResponse {
            $page = $this->handler->handle($query);

            return $this->success(
                data: DailySessionResource::collection($page->items()),
                meta: ['pagination' => $this->pageMeta($page), 'date' => $query->date]
                    + ($request->validated('date') === null ? ['chosen' => ['date' => $query->date]] : []),
            );
        });
    }
}
