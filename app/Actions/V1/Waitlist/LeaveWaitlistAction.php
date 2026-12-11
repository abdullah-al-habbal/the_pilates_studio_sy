<?php

declare(strict_types=1);

namespace App\Actions\V1\Waitlist;

use App\Commands\Waitlist\LeaveWaitlistCommand;
use App\Handlers\V1\Waitlist\LeaveWaitlistHandler;
use App\Http\Resources\Api\V1\WaitlistEntryResource;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

#[Group('Waitlist')]
final readonly class LeaveWaitlistAction
{
    use WaitlistActionResponses;

    public function __construct(
        private LeaveWaitlistHandler $handler,
    ) {}

    #[Endpoint('Leave a session waitlist', description: 'Takes the client off the waitlist. The entry moves to history with status left.')]
    public function __invoke(Request $request, int $id): JsonResponse
    {
        try {
            $entry = $this->handler->handle(new LeaveWaitlistCommand(
                userId: (int) $request->user()->id,
                entryId: $id,
            ));

            return $this->success(new WaitlistEntryResource($entry));
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'leave', ['user_id' => $request->user()->id, 'entry_id' => $id]);
        }
    }
}
