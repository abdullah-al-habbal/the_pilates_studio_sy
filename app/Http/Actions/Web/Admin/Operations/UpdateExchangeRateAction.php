<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Exceptions\FinancialRuleException;
use App\Handlers\Finance\UpdateExchangeRateHandler;
use App\Http\Requests\Admin\Operations\UpdateExchangeRateRequest;
use App\Services\Finance\Payments\ExchangeRateService;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Quick, app-wide exchange-rate update (operations sidebar + payment-line "Update rate" button).
 * Returns the fresh rates snapshot (new rates_token) and the recent changes, so the UI refreshes
 * open payment editors without another request. 409 RATE_CONFLICT when expected_rate is outdated.
 */
final readonly class UpdateExchangeRateAction
{
    use ApiResponseTrait;

    public function __construct(
        private UpdateExchangeRateHandler $handler,
        private ExchangeRateService $rates,
        private LoggingService $logger,
    ) {}

    public function __invoke(UpdateExchangeRateRequest $request, int $currency): JsonResponse
    {
        if (! Gate::allows('finance.override-rates')) {
            return $this->forbidden('You are not allowed to change exchange rates.');
        }

        try {
            $updated = $this->handler->handle($request->toCommand($currency));

            return $this->success(
                data: $this->rates->snapshot(true) + [
                    'updated' => ['currency_id' => $updated->id, 'code' => $updated->code, 'rate' => $this->rates->currentRate($updated)],
                    'recent_changes' => $this->rates->recentChanges()->all(),
                ],
                message: 'Exchange rate updated.',
            );
        } catch (FinancialRuleException $e) {
            if ($e->errorCode === FinancialRuleException::RATE_CONFLICT) {
                return $this->error($e->errorCode, $e->getMessage(), 409, ['rate' => [$e->getMessage()], ...$e->context]);
            }

            if ($e->errorCode === FinancialRuleException::RATE_CHANGE_FORBIDDEN) {
                return $this->forbidden($e->getMessage(), $e->errorCode);
            }

            return $this->unprocessable($e->getMessage(), ['rate' => [$e->getMessage()], ...$e->context], $e->errorCode);
        } catch (\Throwable $e) {
            $this->logger->error('Operations - UpdateExchangeRate failed: ' . $e->getMessage(), [
                'exception' => $e,
                'currency_id' => $currency,
                'rate' => $request->input('rate'),
            ]);

            return $this->error(message: 'Failed to update the exchange rate.');
        }
    }
}
