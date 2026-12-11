<?php

declare(strict_types=1);

namespace App\Events\Waitlist;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A waiting client got the seat (accepted offer or staff assignment). */
final readonly class WaitlistEntryBooked implements ShouldDispatchAfterCommit
{
    public function __construct(public int $entryId) {}
}
