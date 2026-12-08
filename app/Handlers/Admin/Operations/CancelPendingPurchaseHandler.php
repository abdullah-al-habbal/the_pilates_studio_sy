<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\PendingPurchaseService;

final readonly class CancelPendingPurchaseHandler
{
    public function __construct(
        private PendingPurchaseService $pending,
    ) {}

    public function handle(int $bookingId, User $actor): void
    {
        $this->pending->cancel(Booking::query()->findOrFail($bookingId), $actor, 'cancelled by staff');
    }
}
