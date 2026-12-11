<?php

declare(strict_types=1);

namespace App\Events\Waitlist;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A freed seat was offered to one waiting client (push waitlist_offer). */
final readonly class WaitlistOfferSent implements ShouldDispatchAfterCommit
{
    public function __construct(public int $offerId) {}
}
