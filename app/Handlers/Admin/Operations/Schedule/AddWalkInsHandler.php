<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Commands\Admin\Operations\Schedule\AddWalkInsCommand;
use App\Models\User;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\BookingSession\BookingSessionService;
use App\Services\ClassSession\ClassSessionService;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Adds clients to a class. One who cannot be added does not keep the others out: the answer says who and why. */
final readonly class AddWalkInsHandler
{
    public function __construct(
        private BookingSessionService $seats,
        private ClassSessionEloquentRepository $sessions,
        private ClassSessionService $classSessions,
    ) {}

    /** @return array{added: list<array{id: int, name: string}>, refused: list<array{id: int, name: string, reason: string}>} */
    public function handle(AddWalkInsCommand $command): array
    {
        return DB::transaction(function () use ($command): array {
            $session = $this->sessions->findOrFailForUpdate($command->sessionId);
            $this->classSessions->assertAcceptsWalkIns($session, count($command->userIds));
            $names = User::query()->whereKey($command->userIds)->pluck('fullname', 'id');
            $result = ['added' => [], 'refused' => []];

            foreach ($command->userIds as $id) {
                $person = ['id' => $id, 'name' => (string) $names->get($id)];
                try {
                    $this->seats->oneTimeAttend($id, $command->sessionId, $command->adminId);
                    $result['added'][] = $person;
                } catch (ValidationException $e) {
                    $result['refused'][] = $person + ['reason' => (string) collect($e->errors())->flatten()->first()];
                } catch (DeadlockException $e) {
                    // The database has undone everybody, also the ones already added.
                    throw $e;
                } catch (Throwable $e) {
                    Log::error('Operations - Schedule: walk-in failed: ' . $e->getMessage(), ['session_id' => $command->sessionId, 'user_id' => $id, 'exception' => $e]);
                    $result['refused'][] = $person + ['reason' => __('dashboard.operations_ui.records.errors.failed')];
                }
            }

            return $result;
        });
    }
}
