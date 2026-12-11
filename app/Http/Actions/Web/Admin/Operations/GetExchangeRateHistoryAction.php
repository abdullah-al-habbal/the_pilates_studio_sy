<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Http\Requests\Admin\Operations\GetExchangeRateHistoryRequest;
use App\Services\Finance\Payments\ExchangeRateService;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Recent app-wide rate changes (old -> new, who, when) for the quick rate modal, 5 per page (?page=N).
 */
final readonly class GetExchangeRateHistoryAction
{
    use ApiResponseTrait;

    public function __construct(
        private ExchangeRateService $rates,
        private LoggingService $logger,
    ) {}

    public function __invoke(GetExchangeRateHistoryRequest $request): JsonResponse
    {
        if (! Gate::allows('finance.view-rate-audits')) {
            return $this->forbidden('Only administrators can view rate changes.');
        }

        try {
            return $this->success(data: $this->rates->recentChangesPage($request->page()));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - GetExchangeRateHistory failed: ' . $e->getMessage(), ['exception' => $e, 'page' => $request->input('page')]);

            return $this->error(message: 'Failed to load rate changes.');
        }
    }
}
