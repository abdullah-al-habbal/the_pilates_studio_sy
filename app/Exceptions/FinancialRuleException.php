<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A financial invariant was violated (exact-match, cap, stale rate, permission...).
 * Carries a stable machine code and structured context for the API/UI.
 */
final class FinancialRuleException extends RuntimeException
{
    public const TOTAL_MISMATCH = 'PAYMENT_TOTAL_MISMATCH';
    public const RATE_STALE = 'PAYMENT_RATE_STALE';
    public const DUPLICATE_CURRENCY = 'PAYMENT_DUPLICATE_CURRENCY';
    public const CURRENCY_INACTIVE = 'PAYMENT_CURRENCY_INACTIVE';
    public const AMOUNT_INVALID = 'PAYMENT_AMOUNT_INVALID';
    public const LINES_REQUIRED = 'PAYMENT_LINES_REQUIRED';
    public const LINES_NOT_ALLOWED = 'PAYMENT_LINES_NOT_ALLOWED';
    public const REFUND_EXCEEDS_REMAINING = 'REFUND_EXCEEDS_REMAINING';
    public const REFUND_TOTAL_MISMATCH = 'REFUND_TOTAL_MISMATCH';
    public const RATE_CHANGE_FORBIDDEN = 'RATE_CHANGE_FORBIDDEN';
    public const RATE_INVALID = 'PAYMENT_RATE_INVALID';
    public const RATE_CONFLICT = 'RATE_CONFLICT';

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }
}
