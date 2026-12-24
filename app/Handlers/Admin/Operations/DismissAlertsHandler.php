<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\User;
use App\Repositories\Eloquent\Notification\AdminAlertEloquentRepository;

final readonly class DismissAlertsHandler
{
    public function __construct(
        private AdminAlertEloquentRepository $alerts,
    ) {}

    /** Only the admin's own alerts; null removes them all. */
    public function handle(User $admin, ?string $alertId): void
    {
        $this->alerts->delete($admin, $alertId);
    }
}
