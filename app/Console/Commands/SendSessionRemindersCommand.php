<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Notification\SessionReminderService;
use App\Support\Time\StudioTime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sessions:send-reminders')]
#[Description('Send reminders for class sessions starting within the next hour')]
final class SendSessionRemindersCommand extends Command
{
    public function handle(SessionReminderService $reminders): int
    {
        $now = StudioTime::now();
        $this->info("Reminders sent: {$reminders->send($now, $now->addHour(), 'hour')}.");

        return self::SUCCESS;
    }
}
