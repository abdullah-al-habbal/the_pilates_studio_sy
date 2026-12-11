<?php

declare(strict_types=1);

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Waitlist\WaitlistService;
use Illuminate\Console\Command;

/**
 * Every minute: closes stale entries, expires offers and repairs missed automatic dispatches.
 */
final class ProcessWaitlistCommand extends Command
{
    protected $signature = 'waitlist:process';

    protected $description = 'Close waitlist entries whose class started, was cancelled, or whose account closed';

    public function handle(WaitlistService $waitlist): int
    {
        $result = $waitlist->sweep();

        $this->info("Waitlist sweep: {$result['sessions']} session(s), {$result['entries']} entr(ies) closed, {$result['accounts']} closed account entr(ies), {$result['offers_expired']} offer(s) expired, {$result['offers_sent']} offer(s) dispatched.");

        return self::SUCCESS;
    }
}
