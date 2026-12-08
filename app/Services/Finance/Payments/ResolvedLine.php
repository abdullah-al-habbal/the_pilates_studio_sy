<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\Enums\Finance\PaymentRateSourceEnum;
use Brick\Math\BigRational;

final readonly class ResolvedLine
{
    public function __construct(
        public int $currencyId,
        public string $currencyCode,
        public int $decimalPlaces,
        public int $amount,
        public ?string $rate,
        public PaymentRateSourceEnum $source,
        public string $systemRate,
        public ?string $overrideReason = null,
    ) {}

    public function value(): BigRational
    {
        if ($this->rate === null) {
            throw new \LogicException('A line without a rate has no knowable base value.');
        }

        return ExactMath::value($this->amount, $this->rate);
    }
}
