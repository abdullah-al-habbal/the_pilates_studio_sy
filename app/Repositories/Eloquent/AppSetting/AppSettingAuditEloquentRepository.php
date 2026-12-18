<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\AppSetting;

use App\Models\AppSetting;
use App\Models\AppSettingAudit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class AppSettingAuditEloquentRepository
{
    /**
     * @param  array<string, string>  $old
     * @param  array<string, string>  $new
     */
    public function record(AppSetting $setting, array $old, array $new, int $actorId, ?string $ip): void
    {
        AppSettingAudit::query()->create([
            'app_setting_id' => $setting->id,
            'setting_key' => $setting->key,
            'old_values' => $old,
            'new_values' => $new,
            'changed_by' => $actorId,
            'ip' => $ip,
            'changed_at' => now(),
        ]);
    }

    /** Newest first. */
    public function forKey(string $key, int $perPage): LengthAwarePaginator
    {
        return AppSettingAudit::query()
            ->with('changedBy:id,fullname')
            ->where('setting_key', $key)
            ->latest('id')
            ->paginate($perPage);
    }
}
