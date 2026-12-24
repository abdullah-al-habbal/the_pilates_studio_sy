<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Alerts;

use App\Handlers\Admin\Operations\DismissAlertsHandler;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class DismissAlertsAction
{
    use ApiResponseTrait;

    public function __construct(
        private DismissAlertsHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(Request $request, ?string $alertId = null): JsonResponse
    {
        try {
            $this->handler->handle($request->user(), $alertId);

            return $this->success();
        } catch (\Throwable $e) {
            $this->logger->error('Operations - DismissAlerts failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.alerts.failed'), status: 500);
        }
    }
}
