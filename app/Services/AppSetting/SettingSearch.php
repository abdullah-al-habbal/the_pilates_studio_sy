<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

use App\Models\AppSetting;
use Normalizer;

/**
 * Matches a setting by its name, help text and group name, in every language, whatever the panel language.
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
        $words = array_filter(explode(' ', $this->normalize($search)), fn (string $word): bool => $word !== '');

        if ($words === []) {
            return false;
        }

        $text = $this->normalize(implode(' ', [
            $setting->displayName(),
            ...array_values($setting->getTranslations('name')),
            ...array_values($setting->getTranslations('description')),
            ...array_map(
                fn (string $locale): string => $this->catalog->groupLabel($this->catalog->groupOf($setting->key), $locale),
                SettingValueCodec::LOCALES,
            ),
        ]));

        foreach ($words as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }

    /** Ignores case, diacritics and the Arabic letter forms people mix when typing (أ/ا, ة/ه, ى/ي). */
    private function normalize(string $text): string
    {
        $text = Normalizer::normalize($text, Normalizer::FORM_KD) ?: $text;
        $text = (string) preg_replace(['/[\p{M}ـ]+/u', '/\s+/u'], ['', ' '], $text);

        return trim(strtr(mb_strtolower($text), ['ة' => 'ه', 'ى' => 'ي']));
    }
}
