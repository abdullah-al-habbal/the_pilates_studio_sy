<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Models\Booking;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExchangeRateService;
use App\Services\Finance\Payments\RefundPaymentService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Everything the refund modal shows: sessions, value paid, remaining refundable value, the
 * proportional suggestion (informational) and the original rates. Read-only.
 */
final readonly class GetRefundPreviewAction
{
    use ApiResponseTrait;

    public function __construct(
        private RefundPaymentService $refunds,
        private ExchangeRateService $rates,
    ) {}

    public function __invoke(int $bookingId): JsonResponse
    {
        if (! Gate::allows('finance.refund')) {
            return $this->forbidden('Only main admin can process refunds.');
        }

        $booking = Booking::query()->findOrFail($bookingId);
        $context = $this->refunds->context($booking);

        return $this->success(data: [
            'booking_id' => $booking->id,
            'mode' => $context->incomplete ? 'legacy_same_currency' : 'value',
            'is_free' => $context->isFree,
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
            'suggestion' => $this->refunds->suggestion($booking, $context),
            'rates_token' => $this->rates->ratesToken(),
            'currencies' => $this->rates->activeRates()->all(),
        ]);
    }
}
