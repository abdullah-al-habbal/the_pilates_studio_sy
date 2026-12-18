<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

use App\Enums\AppSettings\SettingInputKindEnum as Kind;
use Closure;
use Illuminate\Support\Facades\Validator;

/** What each kind of value must look like, for what an admin sends and for what is already stored. */
final readonly class SettingRules
{
    /** A browser runs or opens these itself instead of handing the link to the mobile app. */
    private const RESERVED_SCHEMES = ['javascript', 'data', 'vbscript', 'file', 'blob', 'about', 'http', 'https', 'ftp', 'ws', 'wss'];

    public function __construct(private SettingValueCodec $codec) {}

    /**
     * Rules of one edited value (for LOCALIZED_TEXT: of one language). Images have their own field.
     *
     * @return list<mixed>
     */
    public function for(SettingDefinition $definition): array
    {
        $max = 'max:' . $definition->maxLength;

        return [
            $definition->optional ? 'nullable' : 'required',
            ...match ($definition->kind) {
                Kind::LOCALIZED_TEXT => ['string', $max],
                Kind::OPENING_HOURS => ['string', $max, $this->check(fn (string $text): bool => OpeningHours::parse($text) !== null, 'hours')],
                Kind::NUMBER => ['integer', "between:{$definition->min},{$definition->max}"],
                Kind::TOGGLE => ['boolean'],
                Kind::COLOR => ['string', 'regex:/^#(?:[0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/D'],
                Kind::EMAIL => ['string', 'email', $max],
                Kind::PHONE => ['string', 'regex:/^\+?[0-9][0-9 ()\-]{5,24}$/D'],
                Kind::SOCIAL_LINK => ['string', 'url:http,https', $max],
                Kind::LINK_PREFIX => [
                    'string',
                    'regex:/^[A-Za-z][A-Za-z0-9+.\-]*$/D',
                    $this->check(fn (string $text): bool => ! in_array(strtolower($text), self::RESERVED_SCHEMES, true), 'format'),
                    $max,
                ],
                Kind::IMAGE => ['prohibited'],
            },
        ];
    }

    /** Whether a stored value can be shown and used as it is. Missing translations are not an error here. */
    public function accepts(SettingDefinition $definition, string $stored): bool
    {
        if ($definition->kind === Kind::IMAGE || ($definition->optional && $stored === '')) {
            return true;
        }

        $value = $this->codec->decode($definition, $stored);

        if ($definition->kind === Kind::LOCALIZED_TEXT) {
            return array_filter($value, filled(...)) !== [];
        }

        return $value !== null && Validator::make(['value' => $value], ['value' => $this->for($definition)])->passes();
    }

    /** @param Closure(string): bool $passes */
    private function check(Closure $passes, string $error): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($passes, $error): void {
            if (is_string($value) && ! $passes($value)) {
                $fail("dashboard.operations_ui.settings.errors.{$error}")->translate();
            }
        };
    }
}
