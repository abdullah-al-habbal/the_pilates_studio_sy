<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\ListAppSettingsCommand;
use App\Models\AppSetting;
use App\Repositories\Eloquent\AppSetting\AppSettingEloquentRepository;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingDefinition;
use App\Services\AppSetting\SettingSearch;
use Illuminate\Support\Collection;

/**
 * The settings of one group, or every setting that matches a search, in catalog order.
 */
final readonly class ListAppSettingsHandler
{
    public function __construct(
        private AppSettingEloquentRepository $settings,
        private SettingCatalog $catalog,
        private SettingSearch $search,
    ) {}

    /**
     * @return array{settings: Collection<int, AppSetting>, group: string|null, groups: list<array{key: string, label: string, count: int}>, missing: list<string>}
     */
    public function handle(ListAppSettingsCommand $command): array
    {
        $all = $this->settings->index()
            ->sortBy(fn (AppSetting $setting): int => $this->catalog->find($setting->key)?->order ?? PHP_INT_MAX)
            ->toBase();

        $byGroup = $all->groupBy(fn (AppSetting $setting): string => $this->catalog->groupOf($setting->key));

        $groups = collect(SettingCatalog::GROUPS)
            ->filter(fn (string $group): bool => $byGroup->has($group))
            ->map(fn (string $group): array => [
                'key' => $group,
                'label' => $this->catalog->groupLabel($group),
                'count' => $byGroup->get($group)->count(),
            ])->values()->all();

        // A known setting without a row would otherwise disappear without a word.
        $missing = collect($this->catalog->all())
            ->diffKeys($all->keyBy('key'))
            ->map(fn (SettingDefinition $definition): string => $definition->name[app()->getLocale()] ?? $definition->name['en'])
            ->values()->all();

        if (trim($command->search) !== '') {
            return [
                'settings' => $all->filter(fn (AppSetting $setting): bool => $this->search->matches($setting, $command->search))->values(),
                'group' => null,
                'groups' => $groups,
                'missing' => $missing,
            ];
        }

        $group = $command->group ?? $groups[0]['key'] ?? SettingCatalog::GROUPS[0];

        return [
            'settings' => $byGroup->get($group, collect())->values(),
            'group' => $group,
            'groups' => $groups,
            'missing' => $missing,
        ];
    }
}
