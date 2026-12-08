<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\DTOs\Finance\PaymentLineDTO;
use App\Enums\Finance\PaymentDirectionEnum;
use App\Enums\Finance\PaymentOriginEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\ClubExpense;
use App\Models\PaymentEntry;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Outgoing money for a club expense. The payout lines ARE the expense: there is no external base
 * price to match (500,000 SYP rent is not a whole USD amount), so no target applies. Every other
 * principle holds: whole units, exact rate snapshot per line, append-only, audited overrides.
 * Lines are written when the expense is recorded (the money already left); status only decides
 * whether the expense counts in balances.
 */
final class ExpensePaymentService
{
    public function __construct(
        private readonly PaymentLineResolver $resolver,
        private readonly PaymentLedgerService $ledger,
    ) {}

    /**
     * @param  list<PaymentLineDTO>  $lines
     *
     * @throws FinancialRuleException
     */
    public function record(
        ClubExpense $expense,
        array $lines,
        User $actor,
        CarbonInterface $occurredAt,
        ?string $ratesToken = null,
        ?string $idempotencyKey = null,
    ): void {
        if ($lines === []) {
            throw new FinancialRuleException(FinancialRuleException::LINES_REQUIRED, 'At least one payment line is required.');
        }

        $resolved = $this->resolver->resolve($lines, $actor, ratesToken: $ratesToken);

        $this->ledger->record(PaymentDirectionEnum::OUT, PaymentEntry::TYPE_CLUB_EXPENSE, $expense->id, $resolved, $occurredAt, $actor);

        $single = count($resolved) === 1 ? $resolved[0] : null;

        $expense->forceFill([
            'payment_origin' => PaymentOriginEnum::PAID->value,
            'purchase_idempotency_key' => $idempotencyKey,
            'currency_id' => $single?->currencyId,
            'amount' => $single?->amount,
            'exchange_rate_snapshot' => $single?->rate,
        ])->save();
    }
}
