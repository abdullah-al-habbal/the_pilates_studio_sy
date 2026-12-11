<?php

declare(strict_types=1);

namespace App\Events\Waitlist;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** One or more vacancies opened for a session; OfferFreedSeats offers them to the next clients. */
final readonly class WaitlistSeatFreed implements ShouldDispatchAfterCommit
{
    public function __construct(public int $classSessionId) {}
}
