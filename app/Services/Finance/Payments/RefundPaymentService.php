<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\DTOs\Finance\PaymentLineDTO;
use App\DTOs\Finance\RefundRequestDTO;
use App\Enums\Finance\PaymentDirectionEnum;
use App\Enums\Finance\PaymentOriginEnum;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Enums\Finance\RefundTargetKindEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Models\User;
use Brick\Math\BigRational;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Outgoing money for a refund, multi-currency and value based:
 *   V_rem = Σ(in lines ÷ rate) − Σ(earlier refund lines ÷ rate)   (exact rationals)
 * The payout lines must be worth exactly the refund target, and the target can never exceed V_rem.
 * Original entries are never touched. Callers lock the refundable row inside their transaction.
 */
final class RefundPaymentService
{
    public function __construct(
        private readonly PaymentLineResolver $resolver,
        private readonly ExactPaymentCalculator $calculator,
        private readonly PaymentLedgerService $ledger,
        private readonly ExchangeRateService $rates,
    ) {}

    public static function typeOf(Model $refundable): string
    {
        return $refundable instanceof Booking ? PaymentEntry::TYPE_BOOKING : PaymentEntry::TYPE_MERCHANDISE_ORDER;
    }

    /**
     * @return list<string>
     */
    public static function morphNames(Model $refundable): array
    {
        return [$refundable::class, $refundable->getTable()];
    }

    public function findByKey(?string $key): ?Refund
    {
        return ($key === null || $key === '') ? null : Refund::query()->where('purchase_idempotency_key', $key)->first();
    }

    public function context(Model $refundable): RefundContext
    {
        $type = self::typeOf($refundable);
        // A freeze-resume chain is one purchase: the payment sits on the root booking, refunds on any link.
        $payableIds = $refundable instanceof Booking ? $refundable->paymentChainIds() : [(int) $refundable->getKey()];

        $in = PaymentEntry::query()
            ->where('payable_type', $type)
            ->whereIn('payable_id', $payableIds)
            ->where('direction', PaymentDirectionEnum::IN->value)
            ->orderBy('id')
            ->get();

        $refundIds = Refund::query()
            ->whereIn('refundable_type', self::morphNames($refundable))
            ->whereIn('refundable_id', $payableIds)
            ->pluck('id');

        $out = PaymentEntry::query()
            ->where('direction', PaymentDirectionEnum::OUT->value)
            ->where('payable_type', PaymentEntry::TYPE_REFUND)
            ->whereIn('payable_id', $refundIds)
            ->get();

        $incomplete = $in->contains(fn (PaymentEntry $e): bool => $e->rate_incomplete)
            || $out->contains(fn (PaymentEntry $e): bool => $e->rate_incomplete);

        $originalRates = [];
        foreach ($in as $entry) {
            if (! $entry->rate_incomplete) {
                $originalRates[$entry->currency_id] = (string) $entry->rate_applied;
            }
        }

        $remainingByCurrency = [];
        foreach ($in as $entry) {
            $remainingByCurrency[$entry->currency_id] = ($remainingByCurrency[$entry->currency_id] ?? 0) + $entry->amount;
        }
        foreach ($out as $entry) {
            $remainingByCurrency[$entry->currency_id] = ($remainingByCurrency[$entry->currency_id] ?? 0) - $entry->amount;
        }

        $valueIn = $valuePrior = $valueRemaining = null;

        if (! $incomplete) {
            $valueIn = ExactMath::sum($in->map(fn (PaymentEntry $e): BigRational => ExactMath::value($e->amount, (string) $e->rate_applied)));
            $valuePrior = ExactMath::sum($out->map(fn (PaymentEntry $e): BigRational => ExactMath::value($e->amount, (string) $e->rate_applied)));
            $valueRemaining = $valueIn->minus($valuePrior);
        }

        $origin = $refundable->getAttribute('payment_origin');

        return new RefundContext(
            entriesIn: $in,
            entriesOut: $out,
            valueIn: $valueIn,
            valuePrior: $valuePrior,
            valueRemaining: $valueRemaining,
            incomplete: $incomplete,
            isFree: $in->isEmpty() && $origin === PaymentOriginEnum::FREE->value,
            originalRates: $originalRates,
            remainingByCurrency: $remainingByCurrency,
        );
    }

    /**
     * Informational suggestion only: value paid × unused credits ÷ total credits, floored to a whole
     * base unit and clamped to the remaining refundable value. The admin decides the final amount.
     *
     * @return array<string, mixed>
     */
    public function suggestion(Booking $booking, ?RefundContext $context = null): array
    {
        $context ??= $this->context($booking);
        $total = (int) $booking->total_credits;
        $remaining = (int) $booking->remaining_credits;
        $consumed = max(0, $total - $remaining);

        $base = [
            'total_sessions' => $total,
            'consumed_sessions' => $consumed,
            'remaining_sessions' => $remaining,
        ];

        if ($total <= 0 || $context->isFree) {
            return $base + ['available' => false];
        }

        if ($context->incomplete || $context->valueIn === null) {
            $perCurrency = [];
            foreach ($context->remainingByCurrency as $currencyId => $left) {
                $paid = (int) $context->entriesIn->where('currency_id', $currencyId)->sum('amount');
                $perCurrency[] = [
                    'currency_id' => $currencyId,
                    'paid' => $paid,
                    'suggested' => min($left, intdiv($paid * $remaining, $total)),
                ];
            }

            return $base + ['available' => true, 'mode' => RefundTargetKindEnum::LEGACY_SAME_CURRENCY->value, 'per_currency' => $perCurrency];
        }

        $exact = $context->valueIn->multipliedBy($remaining)->dividedBy($total);
        $suggested = min(ExactMath::floorToInt($exact), ExactMath::floorToInt($context->valueRemaining));

        return $base + [
            'available' => true,
            'mode' => RefundTargetKindEnum::WHOLE_BASE->value,
            'value_paid' => ExactMath::format($context->valueIn),
            'value_per_session' => ExactMath::format($context->valueIn->dividedBy($total)),
            'suggested_exact' => ExactMath::format($exact),
            'suggested_base_amount' => $suggested,
            'remaining_refundable' => ExactMath::format($context->valueRemaining),
        ];
    }

    /**
     * Validates and records the refund. The caller guarantees domain eligibility (status, credits...).
     *
     * @throws FinancialRuleException
     */
    public function refund(
        Model $refundable,
        RefundRequestDTO $request,
        User $actor,
        CarbonInterface $at,
        ?Booking $booking = null,
    ): Refund {
        if (($replayed = $this->findByKey($request->purchaseKey)) !== null) {
            return $replayed;
        }

        $context = $this->context($refundable);
        $suggestion = $booking !== null ? $this->suggestion($booking, $context) : null;

        if ($context->isFree || ($context->entriesIn->isEmpty() && $refundable->getAttribute('payment_origin') === PaymentOriginEnum::FREE->value)) {
            if (($request->lines ?? []) !== []) {
                throw new FinancialRuleException(FinancialRuleException::LINES_NOT_ALLOWED, 'This purchase was free; nothing can be refunded in money.');
            }

            return $this->createRefund($refundable, $request, $actor, $at, [], null, null, $suggestion, PaymentOriginEnum::FREE);
        }

        if ($context->entriesIn->isEmpty()) {
            throw new FinancialRuleException(FinancialRuleException::REFUND_EXCEEDS_REMAINING, 'No recorded payment exists for this purchase.');
        }

        $lines = $request->lines;
        $kind = $request->targetKind;

        // Old-style request (single amount, no lines): same currency, original rate.
        if ($lines === null) {
            [$lines, $kind] = $this->legacyShape($context, $request);
        }

        if ($context->incomplete || $kind === RefundTargetKindEnum::LEGACY_SAME_CURRENCY) {
            return $this->refundSameCurrency($refundable, $request, $context, $lines, $actor, $at, $suggestion);
        }

        $resolved = $this->resolver->resolve($lines, $actor, $context->originalRates, $request->ratesToken);

        $remaining = $context->valueRemaining;

        if ($kind === RefundTargetKindEnum::FULL_REMAINING) {
            $target = $remaining;
            $targetBase = null;
        } else {
            $kind = RefundTargetKindEnum::WHOLE_BASE;
            $amount = $request->targetAmount;

            if ($amount === null || $amount < 1) {
                throw new FinancialRuleException(FinancialRuleException::AMOUNT_INVALID, 'The refund amount must be a whole number greater than zero.');
            }

            $target = BigRational::of($amount);
            $targetBase = $amount;
        }

        if (! $target->isPositive() || $target->isGreaterThan($remaining)) {
            throw new FinancialRuleException(
                FinancialRuleException::REFUND_EXCEEDS_REMAINING,
                'The refund exceeds the remaining refundable value.',
                ['remaining_refundable' => ExactMath::format($remaining), 'requested' => ExactMath::format($target)],
            );
        }

        $difference = $this->calculator->difference($target, $resolved);

        if (! $difference->isZero()) {
            $explain = $this->calculator->explain($target, $resolved, $this->rates->activeRates());

            throw new FinancialRuleException(
                FinancialRuleException::REFUND_TOTAL_MISMATCH,
                sprintf('The payout is %s the refund by exactly %s (base currency).', $difference->isNegative() ? 'below' : 'above', $explain['difference']),
                $explain,
            );
        }

        return $this->createRefund($refundable, $request, $actor, $at, $resolved, $kind, $targetBase, $suggestion, PaymentOriginEnum::PAID);
    }

    /**
     * Same-currency mode: used when a historical payment has no knowable rate (no base value can be
     * claimed) or for the old single-amount request. Lines only in currencies that were paid, each
     * capped at what is left in that currency. Nothing is converted, so nothing can be invented.
     *
     * @param  list<PaymentLineDTO>  $lines
     */
    private function refundSameCurrency(
        Model $refundable,
        RefundRequestDTO $request,
        RefundContext $context,
        array $lines,
        User $actor,
        CarbonInterface $at,
        ?array $suggestion,
    ): Refund {
        $resolved = [];
        $seen = [];

        foreach ($lines as $line) {
            $currencyId = $line->currencyId;
            $amount = $line->amount;

            if ($amount < 1) {
                throw new FinancialRuleException(FinancialRuleException::AMOUNT_INVALID, 'Refund amounts must be greater than zero.');
            }

            if (isset($seen[$currencyId])) {
                throw new FinancialRuleException(FinancialRuleException::DUPLICATE_CURRENCY, 'Each currency can appear only once in a refund.');
            }
            $seen[$currencyId] = true;

            if (! array_key_exists($currencyId, $context->remainingByCurrency)) {
                throw new FinancialRuleException(
                    FinancialRuleException::CURRENCY_INACTIVE,
                    'Without a recorded exchange rate this purchase can only be refunded in the currency it was paid in.',
                );
            }

            if ($amount > $context->remainingByCurrency[$currencyId]) {
                throw new FinancialRuleException(
                    FinancialRuleException::REFUND_EXCEEDS_REMAINING,
                    'The refund exceeds what is left in this currency.',
                    ['remaining' => $context->remainingByCurrency[$currencyId], 'currency_id' => $currencyId],
                );
            }

            $currency = Currency::findOrFail($currencyId);
            $entry = $context->entriesIn->firstWhere('currency_id', $currencyId);
            $rate = $entry !== null && ! $entry->rate_incomplete ? (string) $entry->rate_applied : null;

            $resolved[] = new ResolvedLine(
                currencyId: $currency->id,
                currencyCode: $currency->code,
                decimalPlaces: $currency->decimal_places,
                amount: $amount,
                rate: $rate,
                source: $rate === null ? PaymentRateSourceEnum::LEGACY_MISSING : PaymentRateSourceEnum::ORIGINAL_RATE,
                systemRate: $rate ?? $this->rates->currentRate($currency),
            );
        }

        if ($resolved === []) {
            throw new FinancialRuleException(FinancialRuleException::LINES_REQUIRED, 'At least one refund line is required.');
        }

        return $this->createRefund($refundable, $request, $actor, $at, $resolved, RefundTargetKindEnum::LEGACY_SAME_CURRENCY, null, $suggestion, PaymentOriginEnum::PAID);
    }

    /**
     * @return array{0: list<PaymentLineDTO>, 1: RefundTargetKindEnum}
     */
    private function legacyShape(RefundContext $context, RefundRequestDTO $request): array
    {
        if ($context->entriesIn->count() !== 1) {
            throw new FinancialRuleException(
                FinancialRuleException::LINES_REQUIRED,
                'This purchase was paid in several currencies; send the refund lines explicitly.',
            );
        }

        $entry = $context->entriesIn->first();
        $left = $context->remainingByCurrency[$entry->currency_id] ?? 0;
        $amount = $request->legacyAmount ?? $left;

        return [[new PaymentLineDTO((int) $entry->currency_id, (int) $amount)], RefundTargetKindEnum::LEGACY_SAME_CURRENCY];
    }

    /**
     * @param  list<ResolvedLine>  $lines
     * @param  array<string, mixed>|null  $suggestion
     */
    private function createRefund(
        Model $refundable,
        RefundRequestDTO $request,
        User $actor,
        CarbonInterface $at,
        array $lines,
        ?RefundTargetKindEnum $kind,
        ?int $targetBase,
        ?array $suggestion,
        PaymentOriginEnum $origin,
    ): Refund {
        $single = count($lines) === 1 ? $lines[0] : null;
        $isBooking = $refundable instanceof Booking;

        $refund = Refund::create([
            'refundable_type' => $refundable::class,
            'refundable_id' => $refundable->getKey(),
            'user_id' => $isBooking ? $refundable->user_id : $refundable->customer_id,
            'currency_id' => $single?->currencyId,
            'amount' => $single?->amount ?? ($lines === [] ? 0 : null),
            'exchange_rate_snapshot' => $single?->rate,
            'reason' => $request->reason,
            'refunded_by' => $actor->id,
            'refunded_at' => $at,
        ]);

        $refund->forceFill([
            'payment_origin' => $origin->value,
            'purchase_idempotency_key' => $request->purchaseKey,
            'target_kind' => $kind?->value,
            'target_base_amount' => $targetBase,
            'suggested_base_amount' => $suggestion['suggested_base_amount'] ?? null,
            'suggestion_context' => $suggestion,
        ])->save();

        $this->ledger->record(PaymentDirectionEnum::OUT, PaymentEntry::TYPE_REFUND, $refund->id, $lines, $at, $actor);

        return $refund->refresh();
    }
}
