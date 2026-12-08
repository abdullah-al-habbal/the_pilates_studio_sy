<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Models\MerchandiseOrder;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExchangeRateService;
use App\Services\Finance\Payments\RefundPaymentService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Refund modal data for a store order: value paid, what is still refundable, original rates.
 * Read-only; main_admin only (same rule as booking refunds).
 */
final readonly class GetMerchandiseRefundPreviewAction
{
    use ApiResponseTrait;

    public function __construct(
        private RefundPaymentService $refunds,
        private ExchangeRateService $rates,
    ) {}

    public function __invoke(int $orderId): JsonResponse
    {
        if (! Gate::allows('finance.refund')) {
            return $this->forbidden('Only main admin can process refunds.');
        }

        $order = MerchandiseOrder::query()->findOrFail($orderId);
        $context = $this->refunds->context($order);

        return $this->success(data: [
            'order_id' => $order->id,
            'mode' => $context->incomplete ? 'legacy_same_currency' : 'value',
            'is_free' => $context->isFree,
            'quantity' => $order->quantity,
            'value_paid' => $context->valueIn !== null ? ExactMath::format($context->valueIn) : null,
            'remaining_refundable' => $context->valueRemaining !== null ? ExactMath::format($context->valueRemaining) : null,
            'remaining_by_currency' => $context->remainingByCurrency,
            'original_rates' => $context->originalRates,
            'entries' => $context->entriesIn->map(fn ($e) => [
                'currency_id' => $e->currency_id,
                'currency_code' => $e->currency_code,
                'amount' => $e->amount,
                'rate' => $e->rate_applied,
                'rate_incomplete' => $e->rate_incomplete,
            ])->values(),
            'rates_token' => $this->rates->ratesToken(),
            'currencies' => $this->rates->activeRates()->all(),
        ]);
    }
}
