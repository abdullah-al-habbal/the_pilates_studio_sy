<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use Brick\Math\BigRational;

final class ExactPaymentCalculator
{
    /**
     * @param  list<ResolvedLine>  $lines
     */
    public function total(array $lines): BigRational
    {
        return ExactMath::sum(array_map(fn (ResolvedLine $l): BigRational => $l->value(), $lines));
    }

    /**
     * Positive = lines are worth more than the target, negative = less. Zero = exact match.
     *
     * @param  list<ResolvedLine>  $lines
     */
    public function difference(BigRational $target, array $lines): BigRational
    {
        return $this->total($lines)->minus($target);
    }

    /**
     * Whole-unit amounts per currency that would exactly cover a shortfall (only currencies where
     * the exact value is a whole number). Nothing is rounded: a currency is offered or it is not.
     *
     * @param  iterable<array{id: int, code: string, rate: string}>  $rates
     *
     * @return list<array{currency_id: int, code: string, amount: int}>
     */
    public function closingOptions(BigRational $shortfall, iterable $rates): array
    {
        if (! $shortfall->isPositive()) {
            return [];
        }

        $options = [];

        foreach ($rates as $rate) {
            $amount = ExactMath::toWholeInt($shortfall->multipliedBy(BigRational::of($rate['rate'])));

            if ($amount !== null && $amount > 0) {
                $options[] = ['currency_id' => $rate['id'], 'code' => $rate['code'], 'amount' => $amount];
            }
        }

        return $options;
    }

    /**
     * Structured explanation of a mismatch for API/UI consumers.
     *
     * @param  list<ResolvedLine>  $lines
     * @param  iterable<array{id: int, code: string, rate: string}>  $rates
     *
     * @return array<string, mixed>
     */
    public function explain(BigRational $target, array $lines, iterable $rates): array
    {
        $difference = $this->difference($target, $lines);
        $below = $difference->isNegative();

        return [
            'target' => ExactMath::format($target),
            'total' => ExactMath::format($this->total($lines)),
            'difference' => ExactMath::format($difference->abs()),
            'difference_direction' => $below ? 'below' : 'above',
            'closing_options' => $below ? $this->closingOptions($difference->negated(), $rates) : [],
        ];
    }
}
