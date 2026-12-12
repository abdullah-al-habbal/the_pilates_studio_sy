<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Scheduler\Waitlist;

use App\Commands\Admin\Scheduler\Waitlist\AddToWaitlistCommand;
use App\Handlers\Admin\Scheduler\AddToWaitlistHandler;
use App\Http\Requests\Admin\Scheduler\AddToWaitlistRequest;
use Illuminate\Http\JsonResponse;
use Throwable;

final class AddToWaitlistAction
{
    use AdminWaitlistResponses;

    public function __construct(
        private readonly AddToWaitlistHandler $handler,
    ) {}

    public function __invoke(AddToWaitlistRequest $request, int $sessionId): JsonResponse
    {
        $context = ['session_id' => $sessionId, 'user_id' => (int) $request->validated('user_id'), 'admin_id' => $request->user()->id];

        try {
            $entry = $this->handler->handle(new AddToWaitlistCommand(
                sessionId: $sessionId,
                userId: (int) $request->validated('user_id'),
                adminId: (int) $request->user()->id,
                replaceEntryId: $request->validated('replace_entry_id') !== null ? (int) $request->validated('replace_entry_id') : null,
            ));

            return $this->created(['id' => $entry->id, 'status' => $entry->status->value]);
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'add', $context);
        }
    }
}
