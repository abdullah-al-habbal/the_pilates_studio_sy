<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\DTOs\Finance\PaymentLineDTO;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\Currency;
use App\Models\User;

/**
 * Turns raw request lines into validated, rate-resolved lines.
 * Server-side authority: whole units, active currency, one line per currency, audited overrides.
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
    public function resolve(array $lines, ?User $actor, array $originalRates = [], ?string $ratesToken = null): array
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
            $defaultRate = $originalRates[$currencyId] ?? $systemRate;
            $defaultSource = isset($originalRates[$currencyId])
                ? PaymentRateSourceEnum::ORIGINAL_RATE
                : PaymentRateSourceEnum::SYSTEM;

            $rate = $defaultRate;
            $source = $defaultSource;
            $reason = null;

            if ($line->rate !== null) {
                if ($actor === null || ! $actor->isAdmin()) {
                    throw new FinancialRuleException(FinancialRuleException::RATE_CHANGE_FORBIDDEN, 'You are not allowed to override exchange rates.');
                }

                $override = ExactMath::normalizeRate($line->rate);

                if ($this->rates->isBase($currency) && $override !== ExactMath::storedRate(1)) {
                    throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'The base currency rate is fixed at 1.');
                }

                if ($override !== $defaultRate) {
                    $reason = trim((string) $line->rateReason);

                    if ($reason === '') {
                        throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'A reason is required for a manual rate override.');
                    }

                    $rate = $override;
                    $source = PaymentRateSourceEnum::MANUAL_OVERRIDE;
                }
            }

            $resolved[] = new ResolvedLine(
                currencyId: $currency->id,
                currencyCode: $currency->code,
                decimalPlaces: $currency->decimal_places,
                amount: $amount,
                rate: $rate,
                source: $source,
                systemRate: $systemRate,
                overrideReason: $reason,
            );
        }

        return $resolved;
    }
}
