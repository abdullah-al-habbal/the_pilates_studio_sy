<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Alerts;

use App\Handlers\Admin\Operations\ListAlertsHandler;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ListAlertsAction
{
    use ApiResponseTrait;

    public function __construct(
        private ListAlertsHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            return $this->success($this->handler->handle($request->user()));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - ListAlerts failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.alerts.failed'), status: 500);
        }
    }
}
