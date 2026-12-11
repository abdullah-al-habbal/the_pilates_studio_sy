<?php

declare(strict_types=1);

namespace App\DTOs\Finance;

use App\Exceptions\FinancialRuleException;

/**
 * One payment / payout / expense line as submitted: whole currency units in one currency. The rate is
 * never chosen per line: it is the currency's current rate (or, for refunds, the original payment rate).
 * To use a different rate, update the currency rate itself (ExchangeRateService::updateRate()).
 * Immutable and fully typed; the only way raw request data becomes a line is {@see self::fromArray()} /
 * {@see self::listFrom()}, so nothing downstream sees loose arrays.
 */
final readonly class PaymentLineDTO
{
    public function __construct(
        public int $currencyId,
        public int $amount,
    ) {}

    /**
     * @throws FinancialRuleException when the shape or a whole-number field is invalid
     */
    public static function fromArray(mixed $raw): self
    {
        if (! is_array($raw)) {
            throw new FinancialRuleException(FinancialRuleException::AMOUNT_INVALID, 'Each payment line must be an object.');
        }

        // Per-line rates were removed: refuse them loudly instead of silently paying at another rate.
        $rate = $raw['rate'] ?? null;

        if ($rate !== null && $rate !== '') {
            throw new FinancialRuleException(
                FinancialRuleException::RATE_CHANGE_FORBIDDEN,
                'A payment line cannot carry its own exchange rate. Update the currency rate instead.',
            );
        }

        return new self(
            currencyId: self::wholeInt($raw['currency_id'] ?? null, 'currency'),
            amount: self::wholeInt($raw['amount'] ?? null, 'amount'),
        );
    }

    /**
     * @param  array<int, mixed>|null  $raw  null stays null ("no explicit lines"), [] stays an empty list
     *
     * @return list<self>|null
     *
     * @throws FinancialRuleException
     */
    public static function listFrom(?array $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        return array_values(array_map(self::fromArray(...), $raw));
    }

    private static function wholeInt(mixed $value, string $label): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\d{1,18}$/', $value) === 1) {
            return (int) $value;
        }

        // Form libraries (Filament numeric inputs) hand whole numbers over as floats: 150.0 is 150,
        // 150.5 is not a whole number and still fails below.
        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 1e15) {
            return (int) $value;
        }

        throw new FinancialRuleException(FinancialRuleException::AMOUNT_INVALID, "The {$label} must be a whole number.");
    }
}
