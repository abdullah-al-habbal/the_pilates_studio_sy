<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

use App\Models\AppSetting;
use App\Support\Operations\SearchText;

/**
 * Matches a setting by its name, key, help text and group name, in every language, whatever the panel language.
 *
 * Done in PHP, not with SQL LIKE: group names are not in the database, and LIKE cannot ignore Arabic
 * diacritics ("فعّالة" / "فعالة"). The table holds only the predefined settings, so it stays small.
 */
final readonly class SettingSearch
{
    public function __construct(private SettingCatalog $catalog) {}

    /** Every word must appear. An empty search matches nothing. */
    public function matches(AppSetting $setting, string $search): bool
    {
        $text = implode(' ', [
            $setting->displayName(),
            $setting->key,
            ...array_values($setting->getTranslations('name')),
            ...array_values($setting->getTranslations('description')),
            ...array_map(
                fn (string $locale): string => $this->catalog->groupLabel($this->catalog->groupOf($setting->key), $locale),
                SettingValueCodec::LOCALES,
            ),
        ]);

        return SearchText::contains($text, $search);
    }
}
