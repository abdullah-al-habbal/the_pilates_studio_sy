<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Alerts;

use App\Handlers\Admin\Operations\MarkAlertsReadHandler;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class MarkAlertsReadAction
{
    use ApiResponseTrait;

    public function __construct(
        private MarkAlertsReadHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $this->handler->handle($request->user());

            return $this->success();
        } catch (\Throwable $e) {
            $this->logger->error('Operations - MarkAlertsRead failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.alerts.failed'), status: 500);
        }
    }
}
