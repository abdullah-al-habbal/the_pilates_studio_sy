<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\AssignWaitlistSeatHandler;
use App\Http\Requests\Admin\Operations\Schedule\AssignWaitlistSeatRequest;
use App\Http\Resources\Api\V1\WaitlistEntryResource;
use Illuminate\Http\JsonResponse;

/** Books the free spot for one entry, or for the next one that can take it. */
final readonly class AssignWaitlistSeatAction
{
    use RespondsToSchedule;

    public function __construct(private AssignWaitlistSeatHandler $handler) {}

    public function __invoke(AssignWaitlistSeatRequest $request, int $sessionId): JsonResponse
    {
        return $this->answer('waitlist assign', ['session_id' => $sessionId, 'entry_id' => $request->validated('entry_id')], fn (): JsonResponse => $this->success(
            new WaitlistEntryResource($this->handler->handle($request->toCommand($sessionId))),
        ));
    }
}
