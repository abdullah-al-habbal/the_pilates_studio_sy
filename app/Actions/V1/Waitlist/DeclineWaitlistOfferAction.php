<?php

declare(strict_types=1);

namespace App\Actions\V1\Waitlist;

use App\Commands\Waitlist\DeclineWaitlistOfferCommand;
use App\Handlers\V1\Waitlist\DeclineWaitlistOfferHandler;
use App\Http\Resources\Api\V1\WaitlistEntryResource;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

#[Group('Waitlist')]
final readonly class DeclineWaitlistOfferAction
{
    use WaitlistActionResponses;

    public function __construct(private DeclineWaitlistOfferHandler $handler) {}

    #[Endpoint('Decline a waitlist offer', description: 'Declines the pending offer and continues the queue.')]
    public function __invoke(Request $request, int $id): JsonResponse
    {
        try {
            return $this->success(new WaitlistEntryResource($this->handler->handle(new DeclineWaitlistOfferCommand((int) $request->user()->id, $id))));
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'decline', ['user_id' => $request->user()->id, 'entry_id' => $id]);
        }
    }
}
