<?php

declare(strict_types=1);

namespace App\Support\Finance;

use App\Models\Currency;
use App\Models\PaymentEntry;
use App\Services\Currency\CurrencyService;
use App\Support\Time\StudioTime;

/** Money as staff read it, everywhere the same: 1,234.00 USD. In the browser: money() of shared/format.js. */
final class MoneyText
{
    /** Without a currency the amount is in the base currency. */
    public static function of(int|float|null $amount, ?Currency $currency = null): string
    {
        if ($amount === null) {
            return '—';
        }
        $currency ??= once(fn (): Currency => app(CurrencyService::class)->getBaseCurrency());

        return self::write($amount, $currency->code, $currency->decimal_places);
    }

    /** Lines of the payment ledger, one amount per currency: 40.00 USD + 930,000 SYP. */
    public static function lines(iterable $entries): string
    {
        return collect($entries)
            ->map(fn (PaymentEntry $line): string => self::write($line->amount, $line->currency_code, $line->decimal_places))
            ->implode(' + ');
    }

    public static function write(int|float $amount, string $code, int $decimals): string
    {
        return StudioTime::inOrder(number_format($amount, $decimals) . ' ' . $code);
    }
}
