<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\FindPeopleHandler;
use App\Http\Requests\Admin\Operations\Schedule\ListPeopleRequest;
use App\Http\Resources\Admin\Operations\ClientOptionResource;
use Illuminate\Http\JsonResponse;

/** Who can be added to a class as a walk-in, or to its waitlist. */
final readonly class ListPeopleAction
{
    use RespondsToSchedule;

    public function __construct(private FindPeopleHandler $handler) {}

    public function __invoke(ListPeopleRequest $request, int $sessionId): JsonResponse
    {
        return $this->answer('people', ['session_id' => $sessionId], fn (): JsonResponse => $this->paginated(
            $this->handler->handle($request->toQuery($sessionId)),
            ClientOptionResource::class,
        ));
    }
}
