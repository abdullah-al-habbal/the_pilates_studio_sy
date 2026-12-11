<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ClassSession;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\Channels\AppNotificationChannel;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class SessionReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public ClassSession $session) {}

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function via(User $notifiable): array
    {
        return [
            FcmChannel::class,
            AppNotificationChannel::class,
        ];
    }

    public function toFcm(User $notifiable): array
    {
        return $this->buildPayload($notifiable);
    }

    public function toDatabase(User $notifiable): array
    {
        $payload = $this->buildPayload($notifiable);

        return [
            'title' => $payload['title'],
            'message' => $payload['body'],
            'session_id' => $this->session->id,
        ];
    }

    public function toAppNotification(User $notifiable): array
    {
        $locale = in_array($notifiable->preferred_locale ?? 'en', ['en', 'ar'], true) ? ($notifiable->preferred_locale ?? 'en') : 'en';
        $english = $this->buildPayload($notifiable, 'en');
        $arabic = $this->buildPayload($notifiable, 'ar');
        $payload = $locale === 'ar' ? $arabic : $english;

        return [
            'type' => 'session_reminder',
            'title' => ['en' => $english['title'], 'ar' => $arabic['title']],
            'message' => ['en' => $english['body'], 'ar' => $arabic['body']],
            'data' => $payload['data'],
        ];
    }

    protected function buildPayload(User $notifiable, ?string $locale = null): array
    {
        $locale ??= $notifiable->preferred_locale ?? app()->getLocale();

        $class = $this->session->class;
        $classTitle = $class->getTranslation('title', $locale);
        $instructor = $class->instructor?->name ?? 'Instructor';

        $date = $this->session->date->format('M d, Y');
        $time = Carbon::parse($this->session->start_time)->format('g:i A');

        $template = NotificationTemplate::query()
            ->where('key', 'session_reminder')
            ->where('is_active', true)
            ->first();

        $title = $template
            ? $template->getResolvedTitle($locale)
            : 'Class Reminder';

        $defaultBody = sprintf(
            'Your class %s with %s starts at %s on %s',
            $classTitle,
            $instructor,
            $time,
            $date,
        );

        $body = $template
            ? str_replace(
                [':class', ':instructor', ':time', ':date'],
                [$classTitle, $instructor, $time, $date],
                $template->getResolvedBody($locale),
            )
            : $defaultBody;

        return [
            'title' => $title,
            'body' => $body,
            'data' => [
                'session_id' => (string) $this->session->id,
                'type' => 'session_reminder',
            ],
        ];
    }
}
