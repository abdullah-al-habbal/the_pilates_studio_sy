<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations\Schedule;

final readonly class UpdateSessionCapacityCommand
{
    public function __construct(
        public int $sessionId,
        public int $capacity,
        public string $reason,
        public ?int $current = null,
    ) {}
}
