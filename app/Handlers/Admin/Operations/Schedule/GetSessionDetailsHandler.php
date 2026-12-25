<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations\Schedule;

use App\Models\ClassSession;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;

/** One class session with everyone who holds a seat. */
final readonly class GetSessionDetailsHandler
{
    public function __construct(private ClassSessionEloquentRepository $repository) {}

    public function handle(int $sessionId): ClassSession
    {
        return $this->repository->findForSchedule($sessionId);
    }
}
