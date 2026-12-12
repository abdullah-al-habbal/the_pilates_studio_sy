<?php

declare(strict_types=1);

namespace App\Actions\V1\Waitlist;

use App\Commands\Waitlist\JoinWaitlistCommand;
use App\Handlers\V1\Waitlist\JoinWaitlistHandler;
use App\Http\Requests\Api\V1\Waitlist\JoinWaitlistRequest;
use App\Http\Resources\Api\V1\WaitlistEntryResource;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Throwable;

#[Group('Waitlist')]
final readonly class JoinWaitlistAction
{
    use WaitlistActionResponses;

    public function __construct(
        private JoinWaitlistHandler $handler,
    ) {}

    #[Endpoint('Join a session waitlist', description: 'Adds the client to the end of a full session\'s waitlist.')]
    public function __invoke(JoinWaitlistRequest $request): JsonResponse
    {
        $context = ['user_id' => $request->user()->id, 'class_session_id' => (int) $request->validated('class_session_id')];

        try {
            $entry = $this->handler->handle(new JoinWaitlistCommand(
                userId: (int) $request->user()->id,
                classSessionId: (int) $request->validated('class_session_id'),
                replaceEntryId: $request->validated('replace_entry_id') !== null ? (int) $request->validated('replace_entry_id') : null,
            ));

            return $this->created(new WaitlistEntryResource($entry));
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'join', $context);
        }
    }
}
