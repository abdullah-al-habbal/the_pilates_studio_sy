<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\DTOs\Finance\PaymentLineDTO;
use App\Exceptions\FinancialRuleException;
use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\MerchandiseOrder;
use App\Models\Package;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExactPaymentCalculator;
use App\Services\Finance\Payments\ExchangeRateService;
use App\Services\Finance\Payments\PaymentLineResolver;
use App\Services\Finance\Payments\RefundPaymentService;
use App\Traits\ApiResponseTrait;
use Brick\Math\BigRational;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Server-side calculation behind the split-payment form: exact total, exact difference and the
 * single-currency amounts that would close a shortfall. The UI only displays this; the real check
 * runs again on submit. Writes nothing.
 */
final readonly class PreviewPaymentAction
{
    use ApiResponseTrait;

    public function __construct(
        private PaymentLineResolver $resolver,
        private ExactPaymentCalculator $calculator,
        private ExchangeRateService $rates,
        private PricingService $pricing,
        private RefundPaymentService $refunds,
        private CurrencyService $currencies,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', 'in:package,merchandise,refund_booking,refund_merchandise,expense'],
            'package_id' => ['required_if:purpose,package', 'nullable', 'integer'],
            'merchandise_id' => ['required_if:purpose,merchandise', 'nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'refundable_id' => ['required_if:purpose,refund_booking,refund_merchandise', 'nullable', 'integer'],
            'target_kind' => ['nullable', 'in:whole_base,full_remaining'],
            'target_amount' => ['nullable', 'integer', 'min:1'],
            'payments' => ['nullable', 'array', 'max:50'],
            'payments.*.currency_id' => ['required_with:payments', 'integer'],
            'payments.*.amount' => ['required_with:payments', 'integer', 'min:0'],
        ]);

        $originalRates = [];

        try {
            $target = match ($data['purpose']) {
                // An expense has no price to match: the lines are the expense.
                'expense' => null,
                'package' => BigRational::of($this->requiredPrice(Package::query()->findOrFail($data['package_id']))),
                'merchandise' => BigRational::of(
                    $this->requiredPrice(CenterMerchandise::query()->findOrFail($data['merchandise_id'])) * (int) ($data['quantity'] ?? 1),
                ),
                default => $this->refundTarget($data, $originalRates),
            };

            // Zero-amount rows are an unfinished form row, not a payment line. Raw (validated) rows, so
            // a per-line rate is refused here exactly as on submit instead of being silently dropped.
            $lines = PaymentLineDTO::listFrom(array_values(array_filter(
                (array) $request->input('payments', []),
                fn (array $l): bool => (int) ($l['amount'] ?? 0) > 0,
            ))) ?? [];

            $resolved = $this->resolver->resolve($lines, $originalRates);
            $target ??= $this->calculator->total($resolved);
        } catch (FinancialRuleException $e) {
            return $this->success(data: ['valid' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()]);
        }

        $explain = $this->calculator->explain($target, $resolved, $this->rates->activeRates());
        $difference = $this->calculator->difference($target, $resolved);
        // Display text rounded to the base currency's decimals; the exact fields above stay authoritative.
        $scale = $this->currencies->getBaseCurrency()->decimal_places;

        return $this->success(data: $explain + [
            'valid' => ($resolved !== [] || $target->isZero()) && $difference->isZero(),
            'target_display' => ExactMath::display($target, $scale),
            'total_display' => ExactMath::display($this->calculator->total($resolved), $scale),
            'difference_display' => ExactMath::display($difference->abs(), $scale),
            'lines' => array_map(fn ($l): array => [
                'currency_id' => $l->currencyId,
                'amount' => $l->amount,
                'rate' => $l->rate,
                'source' => $l->source->value,
                'base_value' => ExactMath::format($l->value()),
                'base_value_display' => ExactMath::display($l->value(), $scale),
            ], $resolved),
            'rates_token' => $this->rates->ratesToken(),
        ]);
    }

    private function requiredPrice(object $priceable): int
    {
        $price = $this->pricing->getBasePrice($priceable);

        if ($price === null) {
            throw new FinancialRuleException(FinancialRuleException::AMOUNT_INVALID, 'No base price is defined for this item.');
        }

        return $price;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $originalRates  filled by reference
     */
    private function refundTarget(array $data, array &$originalRates): BigRational
    {
        if (! Gate::allows('finance.refund')) {
            throw new FinancialRuleException(FinancialRuleException::RATE_CHANGE_FORBIDDEN, 'Only main admin can process refunds.');
        }

        $refundable = $data['purpose'] === 'refund_booking'
            ? Booking::query()->findOrFail($data['refundable_id'])
            : MerchandiseOrder::query()->findOrFail($data['refundable_id']);

        $context = $this->refunds->context($refundable);
        $originalRates = $context->originalRates;

        if ($context->incomplete || $context->valueRemaining === null) {
            throw new FinancialRuleException(FinancialRuleException::AMOUNT_INVALID, 'This purchase has no exact base value; refund per currency instead.');
        }

        if (($data['target_kind'] ?? 'whole_base') === 'full_remaining') {
            return $context->valueRemaining;
        }

        return BigRational::of((int) ($data['target_amount'] ?? 0));
    }
}
