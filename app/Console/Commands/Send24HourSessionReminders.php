<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Notification\SessionReminderService;
use App\Support\Time\StudioTime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sessions:remind-24h')]
#[Description('Send push notifications the day before class sessions start')]
final class Send24HourSessionReminders extends Command
{
    public function handle(SessionReminderService $reminders): int
    {
        $tomorrow = StudioTime::now()->addDay();
        $this->info("Reminders sent: {$reminders->send($tomorrow->startOfDay(), $tomorrow->endOfDay(), 'day')}.");

        return self::SUCCESS;
    }
}
