<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\DTOs\Finance\PaymentLineDTO;
use App\Enums\Finance\PaymentDirectionEnum;
use App\Enums\Finance\PaymentOriginEnum;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\Currency;
use App\Models\User;
use Brick\Math\BigRational;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Incoming money for a purchase (package booking, merchandise order):
 * full payment in ONE transaction, lines worth exactly the base price, or reject.
 */
final class PurchasePaymentService
{
    public function __construct(
        private readonly PaymentLineResolver $resolver,
        private readonly ExactPaymentCalculator $calculator,
        private readonly PaymentLedgerService $ledger,
        private readonly ExchangeRateService $rates,
    ) {}

    /**
     * @param  list<PaymentLineDTO>  $lines
     *
     * @throws FinancialRuleException
     */
    public function record(
        Model $payable,
        string $payableType,
        int $priceBase,
        array $lines,
        ?User $actor,
        CarbonInterface $occurredAt,
        ?string $ratesToken = null,
        ?string $idempotencyKey = null,
    ): void {
        if ($priceBase === 0) {
            if ($lines !== []) {
                throw new FinancialRuleException(
                    FinancialRuleException::LINES_NOT_ALLOWED,
                    'This purchase is free; no payment lines are accepted.',
                );
            }

            $this->markFree($payable, $idempotencyKey);

            return;
        }

        if ($lines === []) {
            throw new FinancialRuleException(FinancialRuleException::LINES_REQUIRED, 'At least one payment line is required.');
        }

        $resolved = $this->resolver->resolve($lines, $actor, ratesToken: $ratesToken);
        $target = BigRational::of($priceBase);

        $this->assertExactMatch($target, $resolved);

        $this->ledger->record(PaymentDirectionEnum::IN, $payableType, (int) $payable->getKey(), $resolved, $occurredAt, $actor);

        $this->stampPaid($payable, $priceBase, $resolved, $idempotencyKey);
    }

    /**
     * Legacy single-currency request (currency only, server-computed amount). With the split feature
     * on, the converted amount must be a whole number; otherwise the caller must send explicit lines.
     *
     * @throws FinancialRuleException
     */
    public function recordSingleCurrency(
        Model $payable,
        string $payableType,
        int $priceBase,
        int $currencyId,
        ?User $actor,
        CarbonInterface $occurredAt,
        ?string $idempotencyKey = null,
    ): void {
        if ($priceBase === 0) {
            $this->markFree($payable, $idempotencyKey);

            return;
        }

        $currency = Currency::query()->whereKey($currencyId)->where('is_active', true)->first();

        if ($currency === null) {
            throw new FinancialRuleException(FinancialRuleException::CURRENCY_INACTIVE, 'The selected currency is not available.');
        }

        $rate = $this->rates->currentRate($currency);
        $exact = BigRational::of($priceBase)->multipliedBy(BigRational::of($rate));
        $amount = ExactMath::toWholeInt($exact);

        if ($amount === null) {
            throw new FinancialRuleException(
                FinancialRuleException::TOTAL_MISMATCH,
                'The price cannot be paid exactly in this currency alone. Split the payment across currencies.',
                ['target' => (string) $priceBase, 'exact_amount' => ExactMath::format($exact), 'currency' => $currency->code],
            );
        }

        $this->record(
            $payable,
            $payableType,
            $priceBase,
            [new PaymentLineDTO($currencyId, $amount)],
            $actor,
            $occurredAt,
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * Legacy path (feature off): amount was computed by the old rounding conversion and is not
     * required to match exactly. Still written to the ledger so reports stay complete.
     */
    public function recordUnvalidatedSingleLine(
        Model $payable,
        string $payableType,
        int $priceBase,
        int $currencyId,
        int $amount,
        ?User $actor,
        CarbonInterface $occurredAt,
        ?string $idempotencyKey = null,
        ?string $rate = null,
        ?string $overrideReason = null,
    ): void {
        if ($amount <= 0) {
            $this->markFree($payable, $idempotencyKey);

            return;
        }

        $currency = Currency::findOrFail($currencyId);
        $systemRate = $this->rates->currentRate($currency);
        $applied = $rate !== null ? ExactMath::storedRate($rate) : $systemRate;
        $overridden = $applied !== $systemRate;
        $line = new ResolvedLine(
            currencyId: $currency->id,
            currencyCode: $currency->code,
            decimalPlaces: $currency->decimal_places,
            amount: $amount,
            rate: $applied,
            source: $overridden ? PaymentRateSourceEnum::MANUAL_OVERRIDE : PaymentRateSourceEnum::SYSTEM,
            systemRate: $systemRate,
            overrideReason: $overridden ? ($overrideReason ?? 'Manual rate on a back-dated purchase') : null,
        );

        $this->ledger->record(PaymentDirectionEnum::IN, $payableType, (int) $payable->getKey(), [$line], $occurredAt, $actor);
        $this->stampPaid($payable, $priceBase, [$line], $idempotencyKey);
    }

    /**
     * @param  list<ResolvedLine>  $lines
     *
     * @throws FinancialRuleException
     */
    public function assertExactMatch(BigRational $target, array $lines): void
    {
        $difference = $this->calculator->difference($target, $lines);

        if ($difference->isZero()) {
            return;
        }

        $context = $this->calculator->explain($target, $lines, $this->rates->activeRates());
        $below = $difference->isNegative();

        throw new FinancialRuleException(
            FinancialRuleException::TOTAL_MISMATCH,
            sprintf(
                'The payment is %s the price by exactly %s (base currency).',
                $below ? 'below' : 'above',
                $context['difference'],
            ),
            $context,
        );
    }

    private function markFree(Model $payable, ?string $idempotencyKey): void
    {
        $payable->forceFill([
            'price_base_amount' => 0,
            'payment_origin' => PaymentOriginEnum::FREE->value,
            'purchase_idempotency_key' => $idempotencyKey,
        ])->save();
    }

    /**
     * @param  list<ResolvedLine>  $lines
     */
    private function stampPaid(Model $payable, int $priceBase, array $lines, ?string $idempotencyKey): void
    {
        $attributes = [
            'price_base_amount' => $priceBase,
            'payment_origin' => PaymentOriginEnum::PAID->value,
            'purchase_idempotency_key' => $idempotencyKey,
        ];

        // Backward-compatible summary, only meaningful for a single-currency purchase.
        // Multi-line purchases keep these NULL; every reader of the new model uses the ledger.
        if (count($lines) === 1) {
            $attributes['paid_amount'] = $lines[0]->amount;
            $attributes['currency_id'] = $lines[0]->currencyId;
            $attributes['exchange_rate_snapshot'] = $lines[0]->rate;
        } else {
            $attributes['paid_amount'] = null;
            $attributes['currency_id'] = null;
            $attributes['exchange_rate_snapshot'] = null;
        }

        $payable->forceFill($attributes)->save();
    }
}
