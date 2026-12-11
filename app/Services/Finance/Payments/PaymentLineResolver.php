<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\DTOs\Finance\PaymentLineDTO;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\Currency;

/**
 * Turns raw request lines into validated, rate-resolved lines.
 * Server-side authority: whole units, active currency, one line per currency. The rate is always the
 * current system rate, or the original payment rate for currencies already paid (refunds).
 */
final class PaymentLineResolver
{
    public function __construct(private readonly ExchangeRateService $rates) {}

    /**
     * @param  list<PaymentLineDTO>  $lines
     * @param  array<int, string>  $originalRates  currency_id => rate string; default for currencies already paid (refunds)
     *
     * @return list<ResolvedLine>
     *
     * @throws FinancialRuleException
     */
    public function resolve(array $lines, array $originalRates = [], ?string $ratesToken = null): array
    {
        if ($ratesToken !== null && ! hash_equals($this->rates->ratesToken(), $ratesToken)) {
            throw new FinancialRuleException(
                FinancialRuleException::RATE_STALE,
                'Exchange rates changed since this form was opened. Reload the rates and confirm again.',
            );
        }

        $resolved = [];
        $seen = [];

        foreach ($lines as $line) {
            $currencyId = $line->currencyId;
            $amount = $line->amount;

            if ($amount < 1) {
                throw new FinancialRuleException(FinancialRuleException::AMOUNT_INVALID, 'Payment amounts must be whole numbers greater than zero.');
            }

            if (isset($seen[$currencyId])) {
                throw new FinancialRuleException(FinancialRuleException::DUPLICATE_CURRENCY, 'Each currency can appear only once in a payment.');
            }
            $seen[$currencyId] = true;

            $currency = Currency::query()->whereKey($currencyId)->where('is_active', true)->first();

            if ($currency === null) {
                throw new FinancialRuleException(FinancialRuleException::CURRENCY_INACTIVE, 'The selected currency is not available.');
            }

            $systemRate = $this->rates->currentRate($currency);
            $rate = $originalRates[$currencyId] ?? $systemRate;
            $source = isset($originalRates[$currencyId])
                ? PaymentRateSourceEnum::ORIGINAL_RATE
                : PaymentRateSourceEnum::SYSTEM;

            $resolved[] = new ResolvedLine(
                currencyId: $currency->id,
                currencyCode: $currency->code,
                decimalPlaces: $currency->decimal_places,
                amount: $amount,
                rate: $rate,
                source: $source,
                systemRate: $systemRate,
            );
        }

        return $resolved;
    }
}
