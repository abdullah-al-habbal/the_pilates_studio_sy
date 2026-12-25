<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AddNewWalkInCommand;
use App\Handlers\Admin\Operations\Schedule\AddNewWalkInHandler;
use App\Http\Requests\Admin\Operations\CreateClientRequest;
use App\Http\Resources\Admin\Operations\ClientOptionResource;
use Illuminate\Http\JsonResponse;

/** Registers a client who came without an account, and adds them to the class. Both or nothing. */
final readonly class AddNewWalkInAction
{
    use RespondsToSchedule;

    public function __construct(private AddNewWalkInHandler $handler) {}

    public function __invoke(CreateClientRequest $request, int $sessionId): JsonResponse
    {
        return $this->answer('new walk-in', ['session_id' => $sessionId], fn (): JsonResponse => $this->created(
            new ClientOptionResource($this->handler->handle(new AddNewWalkInCommand(
                sessionId: $sessionId,
                fullname: $request->validated('fullname'),
                phoneNumber: $request->validated('phone_number'),
                email: $request->validated('email'),
                dateOfBirth: $request->validated('date_of_birth'),
                password: $request->password(),
                adminId: (int) $request->user()->id,
            ))),
        ));
    }
}
