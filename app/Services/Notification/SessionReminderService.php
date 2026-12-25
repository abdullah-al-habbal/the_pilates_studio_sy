<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Notifications\SessionReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Reminds the clients who hold a seat in the classes that start between two studio instants. */
final class SessionReminderService
{
    /**
     * $kind separates the reminders of one class (an hour before, the day before): each is sent to a client once,
     * however often the command runs.
     *
     * @return int reminders sent
     */
    public function send(CarbonImmutable $from, CarbonImmutable $to, string $kind): int
    {
        $sessions = ClassSession::query()
            ->where('status', ClassSessionStatusEnum::SCHEDULED)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with([
                'class.instructor',
                'bookingSessions' => fn ($seats) => $seats->where('status', BookingSessionStatusEnum::RESERVED),
                'bookingSessions.booking.user.settings',
            ])
            ->get()
            ->filter(fn (ClassSession $session): bool => $session->startsAt()?->betweenIncluded($from, $to) ?? false);

        return $sessions->sum(fn (ClassSession $session): int => $session->bookingSessions
            ->filter(fn (BookingSession $seat): bool => $this->remind($session, $seat, $kind))
            ->count());
    }

    private function remind(ClassSession $session, BookingSession $seat, string $kind): bool
    {
        $user = $seat->booking?->user;

        if ($user === null || ! $user->settings?->allow_notifications || blank($user->fcm_token)) {
            return false;
        }

        $sent = "session-reminder:{$kind}:{$session->id}:{$user->id}";

        if (! Cache::add($sent, true, now()->addDays(2))) {
            return false;
        }

        try {
            $user->notify(new SessionReminderNotification($session));
        } catch (\Throwable $exception) {
            Cache::forget($sent);
            Log::error('Failed sending session reminder', [
                'kind' => $kind,
                'user_id' => $user->id,
                'session_id' => $session->id,
                'exception' => $exception,
            ]);

            return false;
        }

        return true;
    }
}
