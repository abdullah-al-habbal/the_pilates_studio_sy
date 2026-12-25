<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\UpdateSessionCapacityCommand;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class UpdateSessionCapacityHandler
{
    public function __construct(
        private ClassSessionEloquentRepository $repository,
        private WaitlistService $waitlist,
    ) {}

    public function handle(UpdateSessionCapacityCommand $command): void
    {
        // The row lock only holds inside a transaction; without one, a reservation could land
        // between the reserved count and the update and leave the session over capacity.
        DB::transaction(function () use ($command): void {
            $session = $this->repository->findOrFailForUpdate($command->sessionId);
            $reserved = $this->repository->countReserved($command->sessionId);

            if ($command->capacity < $reserved) {
                throw ValidationException::withMessages([
                    'capacity' => __('dashboard.operations_ui.schedule.errors.capacity_reserved', ['count' => $reserved]),
                ]);
            }

            $oldCapacity = (int) $session->total_spots;
            if ($command->current !== null && $command->current !== $oldCapacity) {
                throw ValidationException::withMessages([
                    'capacity' => __('dashboard.operations_ui.schedule.errors.capacity_changed', ['count' => $oldCapacity]),
                ]);
            }

            $session->update(['total_spots' => $command->capacity]);

            if ($command->capacity > $oldCapacity) {
                $this->waitlist->onSeatsFreed($session, $command->capacity - $oldCapacity, WaitlistVacancySourceEnum::CAPACITY_RAISE);
            } elseif ($command->capacity < $oldCapacity) {
                $this->waitlist->reconcileVacanciesWithCapacity($session);
            }

            Log::info('[Capacity:Session]', [
                'session_id' => $command->sessionId,
                'class_id' => $session->class_id,
                'old_capacity' => $oldCapacity,
                'new_capacity' => $command->capacity,
                'reserved' => $reserved,
                'admin_id' => Auth::id(),
                'reason' => $command->reason,
            ]);
        });
    }
}
