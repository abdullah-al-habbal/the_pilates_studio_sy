<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AddWalkInsCommand;
use App\Handlers\Admin\Operations\Schedule\AddWalkInsHandler;
use App\Http\Requests\Admin\Operations\Schedule\AddWalkInsRequest;
use Illuminate\Http\JsonResponse;

/** Answers who was added, and who was not and why. */
final readonly class AddWalkInsAction
{
    use RespondsToSchedule;

    public function __construct(private AddWalkInsHandler $handler) {}

    public function __invoke(AddWalkInsRequest $request, int $sessionId): JsonResponse
    {
        return $this->answer('walk-ins', ['session_id' => $sessionId], function () use ($request, $sessionId): JsonResponse {
            $result = $this->handler->handle(new AddWalkInsCommand($sessionId, $request->userIds(), (int) $request->user()->id));
            if ($result['added'] !== []) {
                return $this->success($result);
            }
            $reasons = array_map(fn (array $refused): string => "{$refused['name']}: {$refused['reason']}", $result['refused']);

            return $this->unprocessable($reasons[0], ['user_ids' => [implode(' ', $reasons)]]);
        });
    }
}
