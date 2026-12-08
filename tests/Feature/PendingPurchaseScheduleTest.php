<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PendingPurchaseScheduleTest extends TestCase
{
    #[Test]
    public function stale_pending_purchases_are_cancelled_by_a_loaded_schedule_entry(): void
    {
        $commands = collect(app(Schedule::class)->events())->pluck('command')->implode("\n");

        $this->assertStringContainsString('bookings:cancel-stale-pending', $commands, 'the schedule must live in routes/console/console.php, the only console file that is loaded');
    }
}
