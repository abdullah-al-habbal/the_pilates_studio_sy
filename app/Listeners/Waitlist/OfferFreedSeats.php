<?php

declare(strict_types=1);

namespace App\Listeners\Waitlist;

use App\Events\Waitlist\WaitlistOfferEnded;
use App\Events\Waitlist\WaitlistSeatFreed;
use App\Models\WaitlistOffer;
use App\Services\Log\LoggingService;
use App\Services\Waitlist\WaitlistOfferService;
use Throwable;

final readonly class OfferFreedSeats
{
    public function __construct(private WaitlistOfferService $offers, private LoggingService $logger) {}

    public function handle(WaitlistSeatFreed|WaitlistOfferEnded $event): void
    {
        try {
            $sessionId = $event instanceof WaitlistSeatFreed
                ? $event->classSessionId
                : (int) (WaitlistOffer::query()->with('vacancy')->find($event->offerId)?->vacancy?->class_session_id ?? 0);
            if ($sessionId > 0) {
                $this->offers->dispatchOffers($sessionId);
            }
        } catch (Throwable $e) {
            $this->logger->error('[Waitlist] Automatic offer dispatch failed', ['error' => $e->getMessage()]);
        }
    }
}
