<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\Models\PaymentEntry;
use Brick\Math\BigRational;
use Illuminate\Support\Collection;

/**
 * What can still be refunded for one booking/order, computed exactly from the ledger.
 */
final readonly class RefundContext
{
    /**
     * @param  Collection<int, PaymentEntry>  $entriesIn
     * @param  Collection<int, PaymentEntry>  $entriesOut
     * @param  array<int, string>  $originalRates  currency_id => original rate (only complete entries)
     * @param  array<int, int>  $remainingByCurrency  currency_id => whole units still refundable in that currency
     */
    public function __construct(
        public Collection $entriesIn,
        public Collection $entriesOut,
        public ?BigRational $valueIn,
        public ?BigRational $valuePrior,
        public ?BigRational $valueRemaining,
        public bool $incomplete,
        public bool $isFree,
        public array $originalRates,
        public array $remainingByCurrency,
    ) {}
}
