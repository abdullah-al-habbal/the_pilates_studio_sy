<?php

declare(strict_types=1);

namespace App\Commands\Waitlist;

final readonly class DeclineWaitlistOfferCommand
{
    public function __construct(public int $userId, public int $entryId) {}
}
