<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\GetSessionWaitlistHandler;
use Illuminate\Http\JsonResponse;

final readonly class GetSessionWaitlistAction
{
    use RespondsToSchedule;

    public function __construct(private GetSessionWaitlistHandler $handler) {}

    public function __invoke(int $sessionId): JsonResponse
    {
        return $this->answer('waitlist', ['session_id' => $sessionId], fn (): JsonResponse => $this->success($this->handler->handle($sessionId)));
    }
}
