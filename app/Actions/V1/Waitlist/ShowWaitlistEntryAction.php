<?php

declare(strict_types=1);

namespace App\Actions\V1\Waitlist;

use App\Handlers\V1\Waitlist\ShowWaitlistEntryHandler;
use App\Http\Resources\Api\V1\WaitlistEntryResource;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

#[Group('Waitlist')]
final readonly class ShowWaitlistEntryAction
{
    use WaitlistActionResponses;

    public function __construct(
        private ShowWaitlistEntryHandler $handler,
    ) {}

    #[Endpoint('Get a waitlist entry', description: 'One of the client\'s own waitlist entries, active or closed.')]
    public function __invoke(Request $request, int $id): JsonResponse
    {
        try {
            return $this->success(new WaitlistEntryResource($this->handler->handle((int) $request->user()->id, $id)));
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'show', ['user_id' => $request->user()->id, 'entry_id' => $id]);
        }
    }
}
