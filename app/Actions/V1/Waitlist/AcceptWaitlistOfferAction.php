<?php

declare(strict_types=1);

namespace App\Actions\V1\Waitlist;

use App\Commands\Waitlist\AcceptWaitlistOfferCommand;
use App\Handlers\V1\Waitlist\AcceptWaitlistOfferHandler;
use App\Http\Resources\Api\V1\BookingSessionResource;
use App\Http\Resources\Api\V1\WaitlistEntryResource;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

#[Group('Waitlist')]
final readonly class AcceptWaitlistOfferAction
{
    use WaitlistActionResponses;

    public function __construct(private AcceptWaitlistOfferHandler $handler) {}

    #[Endpoint('Accept a waitlist offer', description: 'Claims the offered class seat before the offer deadline.')]
    public function __invoke(Request $request, int $id): JsonResponse
    {
        try {
            $entry = $this->handler->handle(new AcceptWaitlistOfferCommand((int) $request->user()->id, $id));

            return $this->created(['entry' => new WaitlistEntryResource($entry), 'booking_session' => new BookingSessionResource($entry->bookingSession)]);
        } catch (Throwable $e) {
            return $this->waitlistError($e, 'accept', ['user_id' => $request->user()->id, 'entry_id' => $id]);
        }
    }
}
