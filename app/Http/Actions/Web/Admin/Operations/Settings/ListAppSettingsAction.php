<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Settings;

use App\Handlers\Admin\Operations\ListAppSettingsHandler;
use App\Http\Requests\Admin\Operations\ListAppSettingsRequest;
use App\Http\Resources\Admin\Operations\AppSettingResource;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

/** ?group= or ?search=: filtering happens here, never in the browser. */
final readonly class ListAppSettingsAction
{
    use ApiResponseTrait;

    public function __construct(
        private ListAppSettingsHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(ListAppSettingsRequest $request): JsonResponse
    {
        try {
            $result = $this->handler->handle($request->toCommand());

            return $this->success(
                data: AppSettingResource::collection($result['settings']),
                meta: [
                    'group' => $result['group'],
                    'groups' => $result['groups'],
                    'missing' => $result['missing'],
                    'total' => $result['settings']->count(),
                ],
            );
        } catch (\Throwable $e) {
            $this->logger->error('Operations - ListAppSettings failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.settings.load_failed'), status: 500);
        }
    }
}
