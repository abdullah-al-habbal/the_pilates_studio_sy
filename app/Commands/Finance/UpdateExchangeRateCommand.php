<?php

declare(strict_types=1);

namespace App\Commands\Finance;

/**
 * App-wide exchange-rate update from the operations quick-rate modal.
 */
final readonly class UpdateExchangeRateCommand
{
    public function __construct(
        public int $currencyId,
        public string $rate,
        public int $actorId,
        public ?string $expectedRate = null,
        public ?string $ip = null,
    ) {}
}
