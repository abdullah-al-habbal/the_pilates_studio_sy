<?php

declare(strict_types=1);

namespace App\Events\Waitlist;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class WaitlistEntryClosed implements ShouldDispatchAfterCommit
{
    public function __construct(public int $entryId, public string $reason) {}
}
