<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Notification;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/** The bell of the operation panel: the `notifications` table, one admin at a time. */
final class AdminAlertEloquentRepository
{
    /** @return Collection<int, DatabaseNotification> newest first */
    public function latest(User $admin, int $limit): Collection
    {
        return $admin->notifications()->limit($limit)->get();
    }

    public function countUnread(User $admin): int
    {
        return $admin->unreadNotifications()->count();
    }

    public function markAllRead(User $admin): void
    {
        $admin->unreadNotifications()->update(['read_at' => now()]);
    }

    /** Null removes them all. */
    public function delete(User $admin, ?string $alertId): void
    {
        $admin->notifications()->when($alertId, fn ($query) => $query->whereKey($alertId))->delete();
    }
}
