<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

/**
 * Every known setting, read from config/app_settings.php (the only place they are defined).
 *
 * A database row whose key is not listed is kept, shown read-only under "Other" and never returned by the
 * public API. Texts (units, on/off sentences, warnings) are in dashboard.operations_ui.settings.
 */
final class SettingCatalog
{
    public const GROUP_OTHER = 'other';

    /** Group order in the panel. */
    public const GROUPS = ['studio', 'website', 'branding', 'social', 'bookings', 'system', self::GROUP_OTHER];

    /** @var array<string, SettingDefinition>|null */
    private ?array $definitions = null;

    public function find(string $key): ?SettingDefinition
    {
        return $this->all()[$key] ?? null;
    }

    public function groupOf(string $key): string
    {
        return $this->find($key)->group ?? self::GROUP_OTHER;
    }

    public function groupLabel(string $group, ?string $locale = null): string
    {
        return __("dashboard.operations_ui.settings.groups.{$group}", [], $locale);
    }

    /** @return list<string> the only keys the public API may return */
    public function publicKeys(): array
    {
        return array_keys(array_filter($this->all(), fn (SettingDefinition $definition): bool => $definition->public));
    }

    /** @return array<string, SettingDefinition> */
    public function all(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $definitions = [];

        foreach (array_values(config('app_settings.defaults', [])) as $order => $entry) {
            $definitions[$entry['key']] = SettingDefinition::fromConfig($entry, $order);
        }

        return $this->definitions = $definitions;
    }
}
