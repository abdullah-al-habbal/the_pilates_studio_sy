<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Scheduler\Waitlist;

use App\Commands\Admin\Scheduler\Waitlist\RemoveFromWaitlistCommand;
use App\Handlers\Admin\Scheduler\RemoveFromWaitlistHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class RemoveFromWaitlistAction
{
    use AdminWaitlistResponses;

    public function __construct(
        private readonly RemoveFromWaitlistHandler $handler,
    ) {}

    public function __invoke(Request $request, int $sessionId, int $entryId): JsonResponse
    {
        try {
            $entry = $this->handler->handle(new RemoveFromWaitlistCommand(
                sessionId: $sessionId,
                entryId: $entryId,
                adminId: (int) $request->user()->id,
            ));

            return $this->success(['id' => $entry->id, 'status' => $entry->status->value]);
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'remove', ['session_id' => $sessionId, 'entry_id' => $entryId, 'admin_id' => $request->user()->id]);
        }
    }
}
