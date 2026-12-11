<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\Exceptions\FinancialRuleException;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * The only place money arithmetic lives. Exact rationals, never float.
 * Rate convention: units of currency per 1 base unit; a line of `a` units is worth a / rate base.
 */
final class ExactMath
{
    public static function value(int $amount, string $rate): BigRational
    {
        return BigRational::of($amount)->dividedBy(BigRational::of($rate));
    }

    /**
     * @param  iterable<BigRational>  $values
     */
    public static function sum(iterable $values): BigRational
    {
        $total = BigRational::zero();

        foreach ($values as $value) {
            $total = $total->plus($value);
        }

        return $total;
    }

    public static function isWhole(BigRational $value): bool
    {
        return $value->getDenominator()->isEqualTo(1);
    }

    /**
     * Largest whole number not above a non-negative value. Used for suggestions only.
     */
    public static function floorToInt(BigRational $value): int
    {
        if ($value->isNegative()) {
            return 0;
        }

        return $value->toScale(0, RoundingMode::Down)->toInt();
    }

    /**
     * The whole number a rational equals, or null when it is not whole.
     */
    public static function toWholeInt(BigRational $value): ?int
    {
        return self::isWhole($value) ? $value->getNumerator()->toInt() : null;
    }

    /**
     * Exact decimal when the value terminates within $maxScale places, otherwise the exact fraction.
     */
    public static function format(BigRational $value, int $maxScale = 8): string
    {
        try {
            $decimal = $value->toScale($maxScale)->strippedOfTrailingZeros();

            return self::plain($decimal);
        } catch (MathException) {
            return $value->getNumerator() . '/' . $value->getDenominator();
        }
    }

    /**
     * Truncated display approximation, e.g. "≈ 33.33". Never used for validation or storage.
     */
    public static function approximate(BigRational $value, int $scale = 2): string
    {
        return '≈ ' . self::plain($value->toScale($scale, RoundingMode::Down));
    }

    /**
     * Display text for a base-currency value: exact when it fits in $scale decimals ("28", "27.5"),
     * otherwise rounded with "≈" ("≈ 27.1"); a non-zero value too small to show is "< 0.01", never "0".
     * Display only: validation and storage always use the exact value.
     */
    public static function display(BigRational $value, int $scale = 2): string
    {
        $scale = max(0, $scale);

        try {
            return self::plain($value->toScale($scale)->strippedOfTrailingZeros());
        } catch (MathException) {
            // Not exact within $scale decimals: fall through to a rounded approximation.
        }

        $rounded = $value->toScale($scale, RoundingMode::HalfUp)->strippedOfTrailingZeros();

        if ($rounded->isZero()) {
            $smallest = BigDecimal::one()->withPointMovedLeft($scale);

            return ($value->isNegative() ? '> -' : '< ') . self::plain($smallest);
        }

        return '≈ ' . self::plain($rounded);
    }

    /**
     * Normalises a rate to the stored DECIMAL(20,8) string, rejecting anything inexact or invalid.
     *
     * @throws FinancialRuleException
     */
    public static function normalizeRate(string|int|float $rate, ?int $maxDecimals = null): string
    {
        $maxDecimals ??= (int) config('payments.rate_max_decimals', 4);

        $text = is_float($rate) ? self::floatToString($rate) : trim((string) $rate);

        // Plain decimal notation only: no signs, exponents or thousands separators.
        if (preg_match('/^\d+(\.\d+)?$/', $text) !== 1) {
            throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'The exchange rate is not a valid number.');
        }

        try {
            $decimal = BigDecimal::of($text);
        } catch (MathException) {
            throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'The exchange rate is not a valid number.');
        }

        if (! $decimal->isPositive()) {
            throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'The exchange rate must be greater than zero.');
        }

        if ($decimal->strippedOfTrailingZeros()->getScale() > $maxDecimals) {
            throw new FinancialRuleException(
                FinancialRuleException::RATE_INVALID,
                "The exchange rate accepts at most {$maxDecimals} decimal places.",
            );
        }

        if (strlen((string) $decimal->getIntegralPart()) > 12) {
            throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'The exchange rate is too large.');
        }

        return (string) $decimal->toScale(8);
    }

    /**
     * Same as normalizeRate but for rates already stored (no decimal-places input limit).
     */
    public static function storedRate(string|int|float $rate): string
    {
        return (string) BigDecimal::of(is_float($rate) ? self::floatToString($rate) : (string) $rate)->toScale(8);
    }

    private static function floatToString(float $value): string
    {
        return rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.');
    }

    private static function plain(BigDecimal $decimal): string
    {
        return $decimal->toScale(max(0, $decimal->getScale()))->__toString();
    }
}
