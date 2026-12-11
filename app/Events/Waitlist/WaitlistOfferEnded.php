<?php

declare(strict_types=1);

namespace App\Events\Waitlist;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A pending offer ended without a claim (declined, expired or withdrawn); the next client may be offered. */
final readonly class WaitlistOfferEnded implements ShouldDispatchAfterCommit
{
    public function __construct(public int $offerId) {}
}
