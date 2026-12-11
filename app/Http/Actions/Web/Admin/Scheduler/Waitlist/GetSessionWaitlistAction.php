<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Scheduler\Waitlist;

use App\Handlers\Admin\Scheduler\GetSessionWaitlistHandler;
use Illuminate\Http\JsonResponse;
use Throwable;

final class GetSessionWaitlistAction
{
    use AdminWaitlistResponses;

    public function __construct(
        private readonly GetSessionWaitlistHandler $handler,
    ) {}

    public function __invoke(int $sessionId): JsonResponse
    {
        try {
            return $this->success($this->handler->handle($sessionId));
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'list', ['session_id' => $sessionId]);
        }
    }
}
