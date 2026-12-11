<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Scheduler\Waitlist;

use App\Commands\Admin\Scheduler\Waitlist\AssignWaitlistSeatCommand;
use App\Handlers\Admin\Scheduler\AssignWaitlistSeatHandler;
use App\Http\Requests\Admin\Scheduler\AssignWaitlistSeatRequest;
use App\Http\Resources\Api\V1\WaitlistEntryResource;
use Illuminate\Http\JsonResponse;
use Throwable;

final class AssignWaitlistSeatAction
{
    use AdminWaitlistResponses;

    public function __construct(private readonly AssignWaitlistSeatHandler $handler) {}

    public function __invoke(AssignWaitlistSeatRequest $request, int $sessionId): JsonResponse
    {
        try {
            $entry = $this->handler->handle(new AssignWaitlistSeatCommand(
                $sessionId,
                $request->validated('entry_id') === null ? null : (int) $request->validated('entry_id'),
                (int) $request->user()->id,
            ));

            return $this->success(new WaitlistEntryResource($entry));
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'assign', ['session_id' => $sessionId, 'entry_id' => $request->validated('entry_id')]);
        }
    }
}
