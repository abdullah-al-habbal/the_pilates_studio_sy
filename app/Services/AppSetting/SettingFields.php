<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

use App\Enums\AppSettings\SettingInputKindEnum as Kind;
use App\Models\AppSetting;

/**
 * Splits a setting into the fields an admin edits one by one: `value` (or `value_en` / `value_ar` for a
 * translated text), `description_en` and `description_ar`.
 *
 * Each field has its own version, so two admins who edit different fields do not block each other, and a
 * real conflict can be named.
 */
final readonly class SettingFields
{
    public function __construct(
        private SettingCatalog $catalog,
        private SettingValueCodec $codec,
    ) {}

    /** @return array<string, string> field => stored text */
    public function of(AppSetting $setting): array
    {
        $definition = $this->catalog->find($setting->key);
        $fields = [];

        if ($definition?->kind === Kind::LOCALIZED_TEXT) {
            foreach ($this->codec->decode($definition, $setting->value) as $locale => $text) {
                $fields["value_{$locale}"] = $text;
            }
        } else {
            $fields['value'] = $setting->value;
        }

        foreach (SettingValueCodec::LOCALES as $locale) {
            $fields["description_{$locale}"] = (string) $setting->getTranslation('description', $locale, false);
        }

        return $fields;
    }

    /** @return array<string, string> field => short hash of its stored text */
    public function versions(AppSetting $setting): array
    {
        return array_map(fn (string $text): string => hash('xxh128', $text), $this->of($setting));
    }
}
