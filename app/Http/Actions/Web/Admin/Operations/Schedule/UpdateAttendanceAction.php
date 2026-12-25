<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\UpdateAttendanceCommand;
use App\Enums\AttendanceStatusEnum;
use App\Handlers\Admin\Operations\Schedule\UpdateAttendanceHandler;
use App\Http\Requests\Admin\Operations\Schedule\UpdateAttendanceRequest;
use Illuminate\Http\JsonResponse;

final readonly class UpdateAttendanceAction
{
    use RespondsToSchedule;

    public function __construct(private UpdateAttendanceHandler $handler) {}

    public function __invoke(UpdateAttendanceRequest $request, int $sessionId, int $bookingSessionId): JsonResponse
    {
        return $this->answer('attendance', ['session_id' => $sessionId, 'booking_session_id' => $bookingSessionId], function () use ($request, $sessionId, $bookingSessionId): JsonResponse {
            $this->handler->handle(new UpdateAttendanceCommand(
                classSessionId: $sessionId,
                bookingSessionId: $bookingSessionId,
                status: AttendanceStatusEnum::from($request->validated('status')),
                updatedByAdminId: (int) $request->user()->id,
            ));

            return $this->updated();
        });
    }
}
