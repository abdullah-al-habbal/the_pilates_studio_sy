<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\GetSessionDetailsHandler;
use App\Http\Resources\Admin\Operations\Schedule\SessionDetailsResource;
use Illuminate\Http\JsonResponse;

final readonly class ShowSessionAction
{
    use RespondsToSchedule;

    public function __construct(private GetSessionDetailsHandler $handler) {}

    public function __invoke(int $sessionId): JsonResponse
    {
        return $this->answer('show', ['session_id' => $sessionId], fn (): JsonResponse => $this->success(
            new SessionDetailsResource($this->handler->handle($sessionId)),
        ));
    }
}
