<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\User;
use Illuminate\Notifications\Notification;

final class AppNotificationChannel
{
    public function send(User $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toAppNotification')) {
            return;
        }
        /** @var array{type:string,title:array{en:string,ar:string},message:array{en:string,ar:string},data:array<string,mixed>} $payload */
        $payload = $notification->toAppNotification($notifiable);
        $notifiable->appNotifications()->create($payload);
    }
}
