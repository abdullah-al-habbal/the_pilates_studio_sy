<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\GetScheduledDaysHandler;
use App\Http\Requests\Admin\Operations\Schedule\ListScheduledDaysRequest;
use Illuminate\Http\JsonResponse;

/** The days that have classes, to mark them in the calendar. */
final readonly class ListScheduledDaysAction
{
    use RespondsToSchedule;

    public function __construct(private GetScheduledDaysHandler $handler) {}

    public function __invoke(ListScheduledDaysRequest $request): JsonResponse
    {
        return $this->answer('days', $request->validated(), fn (): JsonResponse => $this->success(
            $this->handler->handle($request->from(), $request->until()),
        ));
    }
}
