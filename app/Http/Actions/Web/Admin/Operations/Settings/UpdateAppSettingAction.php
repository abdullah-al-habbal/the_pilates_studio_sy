<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Settings;

use App\Exceptions\AppSettingUpdateException;
use App\Handlers\Admin\Operations\UpdateAppSettingHandler;
use App\Http\Requests\Admin\Operations\UpdateAppSettingRequest;
use App\Http\Resources\Admin\Operations\AppSettingResource;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

/**
 * PUT for every kind of value, multipart POST …/image for pictures.
 * 409 SETTING_CONFLICT names the fields another admin changed and returns the current setting.
 */
final readonly class UpdateAppSettingAction
{
    use ApiResponseTrait;

    public function __construct(
        private UpdateAppSettingHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(UpdateAppSettingRequest $request, int $settingId): JsonResponse
    {
        try {
            $setting = $this->handler->handle($request->toCommand());

            return $this->success(new AppSettingResource($setting), message: __('dashboard.operations_ui.settings.saved'));
        } catch (AppSettingUpdateException $e) {
            return $e->errorCode === AppSettingUpdateException::CONFLICT
                ? $this->error($e->errorCode, $e->getMessage(), 409, ['fields' => $e->fields, 'current' => new AppSettingResource($e->setting)])
                : $this->unprocessable($e->getMessage(), code: $e->errorCode);
        } catch (\Throwable $e) {
            $this->logger->error('Operations - UpdateAppSetting failed: ' . $e->getMessage(), [
                'exception' => $e,
                'setting_id' => $settingId,
            ]);

            return $this->error(message: __('dashboard.operations_ui.settings.save_failed'), status: 500);
        }
    }
}
