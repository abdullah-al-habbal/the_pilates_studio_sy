<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Settings;

use App\Http\Resources\Admin\Operations\AppSettingResource;
use App\Repositories\Eloquent\AppSetting\AppSettingEloquentRepository;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class ShowAppSettingAction
{
    use ApiResponseTrait;

    public function __construct(
        private AppSettingEloquentRepository $settings,
        private LoggingService $logger,
    ) {}

    public function __invoke(int $settingId): JsonResponse
    {
        if (! Gate::allows('settings.manage')) {
            return $this->forbidden();
        }

        try {
            return $this->success(new AppSettingResource($this->settings->findOrFail($settingId)));
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Operations - ShowAppSetting failed: ' . $e->getMessage(), [
                'exception' => $e,
                'setting_id' => $settingId,
            ]);

            return $this->error(message: __('dashboard.operations_ui.settings.load_failed'), status: 500);
        }
    }
}
