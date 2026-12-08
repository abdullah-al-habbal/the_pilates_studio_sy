<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Booking\PendingPurchaseService;
use Illuminate\Console\Command;

final class CancelStalePendingPurchasesCommand extends Command
{
    protected $signature = 'bookings:cancel-stale-pending {--hours= : Override payments.pending_purchase_ttl_hours}';

    protected $description = 'Cancel mobile purchases nobody confirmed in time (they never held credits or money)';

    public function handle(PendingPurchaseService $pending): int
    {
        $hours = (int) ($this->option('hours') ?: config('payments.pending_purchase_ttl_hours'));

        $this->info("Cancelled {$pending->cancelStale($hours)} pending purchase(s) older than {$hours}h.");

        return self::SUCCESS;
    }
}
