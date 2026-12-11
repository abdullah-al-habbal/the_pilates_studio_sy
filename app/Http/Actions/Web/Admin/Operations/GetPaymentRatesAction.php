<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Services\Finance\Payments\ExchangeRateService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Current rates + a fingerprint token. The split-payment UI sends the token back with the payment;
 * the server rejects it (PAYMENT_RATE_STALE) when any rate changed in between.
 * `can_override_rates` tells the UI whether to offer the quick rate update (finance.override-rates).
 */
final readonly class GetPaymentRatesAction
{
    use ApiResponseTrait;

    public function __construct(private ExchangeRateService $rates) {}

    public function __invoke(): JsonResponse
    {
        return $this->success(data: $this->rates->snapshot(Gate::allows('finance.override-rates')));
    }
}
