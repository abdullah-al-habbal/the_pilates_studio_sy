<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\User;
use App\Repositories\Eloquent\Notification\AdminAlertEloquentRepository;

final readonly class MarkAlertsReadHandler
{
    public function __construct(
        private AdminAlertEloquentRepository $alerts,
    ) {}

    public function handle(User $admin): void
    {
        $this->alerts->markAllRead($admin);
    }
}
