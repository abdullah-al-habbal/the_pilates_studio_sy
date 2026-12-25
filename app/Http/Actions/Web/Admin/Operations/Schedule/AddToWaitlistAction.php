<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\AddToWaitlistHandler;
use App\Http\Requests\Admin\Operations\Schedule\AddToWaitlistRequest;
use Illuminate\Http\JsonResponse;

final readonly class AddToWaitlistAction
{
    use RespondsToSchedule;

    public function __construct(private AddToWaitlistHandler $handler) {}

    public function __invoke(AddToWaitlistRequest $request, int $sessionId): JsonResponse
    {
        return $this->answer('waitlist add', ['session_id' => $sessionId, 'user_id' => $request->validated('user_id')], function () use ($request, $sessionId): JsonResponse {
            $entry = $this->handler->handle($request->toCommand($sessionId));

            return $this->created(['id' => $entry->id, 'status' => $entry->status->value]);
        });
    }
}
