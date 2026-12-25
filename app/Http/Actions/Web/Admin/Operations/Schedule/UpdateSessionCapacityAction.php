<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Handlers\Admin\Operations\Schedule\UpdateSessionCapacityHandler;
use App\Http\Requests\Admin\Operations\Schedule\UpdateSessionCapacityRequest;
use Illuminate\Http\JsonResponse;

final readonly class UpdateSessionCapacityAction
{
    use RespondsToSchedule;

    public function __construct(private UpdateSessionCapacityHandler $handler) {}

    public function __invoke(UpdateSessionCapacityRequest $request, int $sessionId): JsonResponse
    {
        return $this->answer('capacity', ['session_id' => $sessionId], function () use ($request, $sessionId): JsonResponse {
            $this->handler->handle($request->toCommand($sessionId));

            return $this->updated();
        });
    }
}
