<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Scheduler;

use App\Repositories\Eloquent\User\UserEloquentRepository;
use App\Services\Waitlist\WaitlistSettings;
use Illuminate\Support\Collection;

final readonly class GetUsersListHandler
{
    public function __construct(
        private UserEloquentRepository $repository,
        private WaitlistSettings $waitlistSettings,
    ) {}

    public function handle(?int $sessionId = null, ?string $purpose = null): Collection
    {
        if ($sessionId !== null && $purpose === 'waitlist') {
            $users = $this->repository->eligibleForWaitlist(
                $sessionId,
                $this->waitlistSettings->joinRequiresCredits(),
                $this->waitlistSettings->maxActivePerUser(),
            )->get();
        } else {
            $users = $sessionId
                ? $this->repository->withoutSeat($sessionId)->get()
                : $this->repository->list();
        }

        return $users->map(fn ($u) => [
            'id' => $u->id,
            'label' => $u->fullname . ($u->phone_number ? ' · ' . $u->phone_number : ''),
        ]);
    }
}
