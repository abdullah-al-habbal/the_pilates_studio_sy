<?php

// filePath: app/Repositories/Eloquent/AppSetting/AppSettingEloquentRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent\AppSetting;

use App\Models\AppSetting;
use Illuminate\Database\Eloquent\Collection;

class AppSettingEloquentRepository
{
    public function __construct(
        private readonly AppSetting $model,
    ) {}

    public function getByKey(string $key): ?AppSetting
    {
        return $this->model->where('key', $key)->first();
    }

    /** @param list<string> $keys */
    public function getByKeys(array $keys): Collection
    {
        return $this->model->newQuery()->whereIn('key', $keys)->orderBy('id')->get();
    }

    public function findOrFail(int $id): AppSetting
    {
        return $this->model->newQuery()->findOrFail($id);
    }

    /** Call inside a transaction. */
    public function findForUpdateOrFail(int $id): AppSetting
    {
        return $this->model->newQuery()->lockForUpdate()->findOrFail($id);
    }

    public function valueIsUsed(string $value): bool
    {
        return $this->model->newQuery()->where('value', $value)->exists();
    }

    public function index(): Collection
    {
        return $this->model->all();
    }
}
