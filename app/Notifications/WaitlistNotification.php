<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\AppNotificationChannel;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

final class WaitlistNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string, int|string|null> $data */
    public function __construct(private readonly string $type, private readonly array $data) {}

    /** @return list<class-string|string> */
    public function via(object $notifiable): array
    {
        return [FcmChannel::class, AppNotificationChannel::class];
    }

    /** @return array{title:string,body:string,data:array<string,string>} */
    public function toFcm(User $notifiable): array
    {
        $locale = in_array($notifiable->preferred_locale, ['en', 'ar'], true) ? $notifiable->preferred_locale : 'en';

        return [
            'title' => trans("waitlist.notifications.{$this->type}.title", [], $locale),
            'body' => trans("waitlist.notifications.{$this->type}.message", [], $locale),
            'data' => array_map(static fn (int|string|null $value): string => (string) ($value ?? ''), ['type' => $this->type] + $this->data),
        ];
    }

    /** @return array{type:string,title:array{en:string,ar:string},message:array{en:string,ar:string},data:array<string,mixed>} */
    public function toAppNotification(User $notifiable): array
    {
        return [
            'type' => $this->type,
            'title' => ['en' => trans("waitlist.notifications.{$this->type}.title", [], 'en'), 'ar' => trans("waitlist.notifications.{$this->type}.title", [], 'ar')],
            'message' => ['en' => trans("waitlist.notifications.{$this->type}.message", [], 'en'), 'ar' => trans("waitlist.notifications.{$this->type}.message", [], 'ar')],
            'data' => $this->data,
        ];
    }
}
