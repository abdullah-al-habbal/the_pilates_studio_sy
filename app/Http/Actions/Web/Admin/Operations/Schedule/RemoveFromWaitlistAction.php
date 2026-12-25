<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\RemoveFromWaitlistCommand;
use App\Handlers\Admin\Operations\Schedule\RemoveFromWaitlistHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RemoveFromWaitlistAction
{
    use RespondsToSchedule;

    public function __construct(private RemoveFromWaitlistHandler $handler) {}

    public function __invoke(Request $request, int $sessionId, int $entryId): JsonResponse
    {
        return $this->answer('waitlist remove', ['session_id' => $sessionId, 'entry_id' => $entryId], function () use ($request, $sessionId, $entryId): JsonResponse {
            $entry = $this->handler->handle(new RemoveFromWaitlistCommand($sessionId, $entryId, (int) $request->user()->id));

            return $this->success(['id' => $entry->id, 'status' => $entry->status->value]);
        });
    }
}
