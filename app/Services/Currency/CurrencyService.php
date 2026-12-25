<?php

declare(strict_types=1);

namespace App\Services\Currency;

use App\Exceptions\CurrencyNotFoundException;
use App\Models\Currency;
use App\Models\PaymentEntry;
use Illuminate\Support\Collection;

class CurrencyService
{
    public function getBaseCurrency(): Currency
    {
        $code = config('currency.base_currency');

        return Currency::where('code', strtoupper($code))
            ->where('is_active', true)
            ->firstOr(fn () => throw CurrencyNotFoundException::forCode($code));
    }

    public function getDefaultCurrency(): Currency
    {
        $code = config('currency.default_currency');

        return Currency::where('code', strtoupper($code))
            ->where('is_active', true)
            ->firstOr(fn () => throw CurrencyNotFoundException::forCode($code));
    }

    public function getCurrencyIdByCode(string $code): ?int
    {
        return Currency::where('code', strtoupper($code))
            ->where('is_active', true)
            ->value('id');
    }

    public function getCode(?int $currencyId = null): string
    {
        $currency = $currencyId
            ? Currency::find($currencyId)
            : $this->getDefaultCurrency();

        if (! $currency) {
            throw CurrencyNotFoundException::forId($currencyId ?? 0);
        }

        return $currency->code;
    }

    public function getAllActiveCurrencies(): Collection
    {
        return Currency::where('is_active', true)->get();
    }

    /** Currencies that are in use, and those switched off that money was once recorded in. */
    public function getReportCurrencies(): Collection
    {
        return Currency::query()
            ->where('is_active', true)
            ->orWhereIn('id', PaymentEntry::query()->select('currency_id'))
            ->orderBy('id')
            ->get();
    }
}
