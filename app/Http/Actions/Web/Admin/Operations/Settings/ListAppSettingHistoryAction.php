<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Settings;

use App\Http\Resources\Admin\Operations\AppSettingAuditResource;
use App\Repositories\Eloquent\AppSetting\AppSettingAuditEloquentRepository;
use App\Repositories\Eloquent\AppSetting\AppSettingEloquentRepository;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Past changes of one setting, newest first. Read-only: there is no route that edits or deletes them. */
final readonly class ListAppSettingHistoryAction
{
    use ApiResponseTrait;

    private const PER_PAGE = 5;

    public function __construct(
        private AppSettingEloquentRepository $settings,
        private AppSettingAuditEloquentRepository $audits,
        private LoggingService $logger,
    ) {}

    public function __invoke(int $settingId): JsonResponse
    {
        if (! Gate::allows('settings.manage')) {
            return $this->forbidden();
        }

        try {
            return $this->paginated(
                $this->audits->forKey($this->settings->findOrFail($settingId)->key, self::PER_PAGE),
                AppSettingAuditResource::class,
            );
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Operations - ListAppSettingHistory failed: ' . $e->getMessage(), [
                'exception' => $e,
                'setting_id' => $settingId,
            ]);

            return $this->error(message: __('dashboard.operations_ui.settings.load_failed'), status: 500);
        }
    }
}
