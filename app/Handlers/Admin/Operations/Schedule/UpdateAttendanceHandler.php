<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\UpdateAttendanceCommand;
use App\Enums\AttendanceStatusEnum;
use App\Repositories\Eloquent\BookingSession\BookingSessionEloquentRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UpdateAttendanceHandler
{
    public function __construct(
        private BookingSessionEloquentRepository $repository,
    ) {}

    public function handle(UpdateAttendanceCommand $command): void
    {
        DB::transaction(function () use ($command): void {
            $bookingSession = $this->repository->find($command->bookingSessionId, true);

            if (! $bookingSession) {
                throw new ModelNotFoundException("Booking session with id {$command->bookingSessionId} not found.");
            }

            if ((int) $bookingSession->class_session_id !== $command->classSessionId) {
                throw ValidationException::withMessages([
                    'booking_session_id' => __('dashboard.operations_ui.schedule.errors.other_class'),
                ]);
            }

            if (! $bookingSession->isReserved()) {
                throw ValidationException::withMessages([
                    'booking_session_id' => __('dashboard.operations_ui.schedule.errors.seat_cancelled'),
                ]);
            }

            // A seat nobody marked is stored as missed too: marking it missed has to be recorded.
            if ($bookingSession->attendance_status === $command->status && $bookingSession->hasRecordedAttendance()) {
                return;
            }

            // Two people at the desk: the second one sees an older list. What was recorded is not turned around in silence.
            if ($bookingSession->hasRecordedAttendance()) {
                throw ValidationException::withMessages(['status' => __('dashboard.operations_ui.schedule.errors.already_recorded', [
                    'status' => __("dashboard.operations_ui.schedule.{$bookingSession->attendance_status->value}"),
                ])]);
            }

            $class = $bookingSession->classSession;
            $refusal = match (true) {
                $command->status === AttendanceStatusEnum::ATTENDED && ! $class?->isCheckInOpen() => 'check_in_not_open',
                $command->status === AttendanceStatusEnum::MISSED && ! $class?->startsAt()?->isPast() => 'missed_before_start',
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['status' => __("dashboard.operations_ui.schedule.errors.{$refusal}")]);
            }

            match ($command->status) {
                AttendanceStatusEnum::ATTENDED => $this->repository->markAttended($command->bookingSessionId, $command->updatedByAdminId),
                AttendanceStatusEnum::MISSED => $this->repository->markMissed($command->bookingSessionId, $command->updatedByAdminId),
            };
        });
    }
}
