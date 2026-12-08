<?php

declare(strict_types=1);

namespace App\Services\Currency;

use App\Models\Currency;
use App\Services\Finance\Payments\ExactMath;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

final readonly class PricingService
{
    public function __construct(
        private CurrencyService $currencyService,
    ) {}

    public function getBasePrice(object $priceable): ?int
    {
        $baseCurrencyId = $this->currencyService->getBaseCurrency()->id;

        return $priceable->prices()
            ->where('currency_id', $baseCurrencyId)
            ->value('amount');
    }

    /**
     * Legacy single-currency conversion (used only while payments.split_enabled is off, and for
     * display). Exact arithmetic with half-up rounding to whole units; never float.
     */
    public function calculateAmount(int $baseAmount, int $targetCurrencyId): int
    {
        if ($baseAmount <= 0) {
            return 0;
        }

        $targetCurrency = Currency::findOrFail($targetCurrencyId);
        $rate = $this->getExchangeRate($targetCurrency);

        if (BigDecimal::of($rate)->isNegativeOrZero()) {
            throw new \InvalidArgumentException(
                "Invalid exchange rate for currency: {$targetCurrency->code}",
            );
        }

        return BigRational::of($baseAmount)
            ->multipliedBy(BigRational::of($rate))
            ->toScale(0, RoundingMode::HalfUp)
            ->toInt();
    }

    private function getExchangeRate(Currency $currency): string
    {
        $baseCode = strtoupper(config('currency.base_currency'));

        if (strtoupper($currency->code) === $baseCode) {
            return '1';
        }

        return ExactMath::storedRate($currency->getRawOriginal('exchange_rate') ?? $currency->getAttributes()['exchange_rate']);
    }

    public function getBaseCurrencyId(): int
    {
        return $this->currencyService->getBaseCurrency()->id;
    }

    public function getExchangeRateForSnapshot(int $targetCurrencyId): float
    {
        $targetCurrency = Currency::findOrFail($targetCurrencyId);
        $baseCode = strtoupper(config('currency.base_currency'));

        if (strtoupper($targetCurrency->code) === $baseCode) {
            return 1.0;
        }

        return (float) $targetCurrency->exchange_rate;
    }
}
