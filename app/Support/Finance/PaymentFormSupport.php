<?php

declare(strict_types=1);

namespace App\Support\Finance;

use App\Models\Currency;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExchangeRateService;
use Brick\Math\BigRational;

/**
 * Helpers for Filament payment-line forms. Display only: the server re-validates everything.
 */
final class PaymentFormSupport
{
    /**
     * Human readable exact check of the lines against a base price.
     *
     * @param  array<int|string, mixed>|null  $lines
     */
    public static function summary(?int $priceBase, ?array $lines): string
    {
        if ($priceBase === null) {
            return 'Select the item first.';
        }

        if ($priceBase === 0) {
            return 'Free: no payment lines needed.';
        }

        $rates = app(ExchangeRateService::class);
        $total = BigRational::zero();

        foreach ($lines ?? [] as $line) {
            $currency = Currency::query()->find($line['currency_id'] ?? null);
            $amount = $line['amount'] ?? null;

            if ($currency === null || ! is_numeric($amount) || (int) $amount < 1) {
                continue;
            }

            $total = $total->plus(ExactMath::value((int) $amount, $rates->currentRate($currency)));
        }

        $difference = $total->minus($priceBase);

        if ($difference->isZero()) {
            return "Exact match: total equals the price ({$priceBase}).";
        }

        $word = $difference->isNegative() ? 'below' : 'above';

        return "Payment is {$word} the price by exactly " . ExactMath::format($difference->abs()) . " (price {$priceBase}, base currency).";
    }

    /**
     * @return array<int, string>
     */
    public static function currencyOptions(): array
    {
        return Currency::query()->where('is_active', true)->pluck('code', 'id')->all();
    }
}
