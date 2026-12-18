<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

use App\Enums\AppSettings\SettingInputKindEnum as Kind;

/**
 * Translates between the stored text of a setting and what an admin edits.
 *
 * The stored formats are a contract with the website, the booking code and the mobile app
 * ("true"/"false", {"en": …, "ar": …}, {"url": …, "icon": …}, "#RRGGBB", "Sun–Thu: 8AM–8PM"): encode()
 * must keep them.
 */
final class SettingValueCodec
{
    /** Languages an admin edits. Other languages found in a stored value are kept. */
    public const LOCALES = ['en', 'ar'];

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** @return string|int|bool|array<string, string>|null null when the stored text is not a value of this kind */
    public function decode(SettingDefinition $definition, string $stored): string|int|bool|array|null
    {
        return match ($definition->kind) {
            Kind::LOCALIZED_TEXT => $this->decodeLocalized($stored),
            Kind::NUMBER => ($number = filter_var(trim($stored), FILTER_VALIDATE_INT)) === false ? null : $number,
            Kind::TOGGLE => blank($stored) ? null : filter_var($stored, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            Kind::COLOR => self::normalizeColor($stored),
            Kind::SOCIAL_LINK => is_string($url = $this->decodeObject($stored)['url'] ?? null) ? $url : null,
            default => $stored,
        };
    }

    /** #abc is the same color as #AABBCC. Null when it is not a hex color. */
    public static function normalizeColor(string $stored): ?string
    {
        if (preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/iD', trim($stored)) !== 1) {
            return null;
        }

        $hex = substr(strtoupper(trim($stored)), 1);

        return '#' . (strlen($hex) === 3 ? preg_replace('/./', '$0$0', $hex) : $hex);
    }

    /**
     * @param  string|int|bool|array<string, string>|null  $value  a validated value; null clears an optional one.
     *                                                             Translated text may hold only the edited languages.
     */
    public function encode(SettingDefinition $definition, string|int|bool|array|null $value, string $stored): string
    {
        return match ($definition->kind) {
            Kind::LOCALIZED_TEXT => json_encode(
                array_merge(
                    $this->decodeObject($stored) ?: $this->decodeLocalized($stored),
                    array_intersect_key((array) $value, array_flip(self::LOCALES)),
                ),
                self::JSON_FLAGS,
            ),
            Kind::NUMBER => (string) (int) $value,
            Kind::TOGGLE => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
            Kind::SOCIAL_LINK => json_encode(
                ['url' => (string) $value] + $this->decodeObject($stored) + ['icon' => $definition->icon],
                self::JSON_FLAGS,
            ),
            Kind::COLOR => self::normalizeColor((string) $value) ?? (string) $value,
            Kind::OPENING_HOURS => OpeningHours::display((string) $value, 'en'),
            default => (string) $value,
        };
    }

    /** @return array<string, string> */
    private function decodeLocalized(string $stored): array
    {
        $decoded = $this->decodeObject($stored);

        // A plain text stored in place of the JSON is what the website shows in every language.
        $fallback = is_array(json_decode($stored, true)) || str_starts_with(ltrim($stored), '{') ? '' : $stored;

        $texts = [];

        foreach (self::LOCALES as $locale) {
            $text = $decoded[$locale] ?? $fallback;
            $texts[$locale] = is_scalar($text) ? (string) $text : '';
        }

        return $texts;
    }

    /** @return array<string, mixed> */
    private function decodeObject(string $stored): array
    {
        $decoded = json_decode($stored, true);

        return is_array($decoded) && ! array_is_list($decoded) ? $decoded : [];
    }
}
