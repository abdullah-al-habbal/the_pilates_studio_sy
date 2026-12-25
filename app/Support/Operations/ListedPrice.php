<?php

declare(strict_types=1);

namespace App\Support\Operations;

use App\Models\CenterMerchandise;
use App\Models\Package;
use App\Services\Currency\CurrencyService;

/** The same price as PricingService::getBasePrice(), read from the prices a list has already loaded: no query per row. */
final class ListedPrice
{
    public static function of(Package|CenterMerchandise $record): ?int
    {
        $base = once(fn (): int => app(CurrencyService::class)->getBaseCurrency()->id);

        return $record->prices->firstWhere('currency_id', $base)?->amount;
    }
}
