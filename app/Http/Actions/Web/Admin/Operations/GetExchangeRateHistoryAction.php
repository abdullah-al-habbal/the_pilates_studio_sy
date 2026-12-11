<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Services\Finance\Payments\ExchangeRateService;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Recent app-wide rate changes (old -> new, who, when) for the quick rate modal.
 */
final readonly class GetExchangeRateHistoryAction
{
    use ApiResponseTrait;

    private const LIMIT = 10;

    public function __construct(
        private ExchangeRateService $rates,
        private LoggingService $logger,
    ) {}

    public function __invoke(): JsonResponse
    {
        if (! Gate::allows('finance.view-rate-audits')) {
            return $this->forbidden('Only administrators can view rate changes.');
        }

        try {
            return $this->success(data: ['recent_changes' => $this->rates->recentChanges(self::LIMIT)->all()]);
        } catch (\Throwable $e) {
            $this->logger->error('Operations - GetExchangeRateHistory failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: 'Failed to load rate changes.');
        }
    }
}
