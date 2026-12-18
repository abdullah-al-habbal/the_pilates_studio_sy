<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

use App\Enums\AppSettings\SettingInputKindEnum;

/** One entry of config/app_settings.php. */
final readonly class SettingDefinition
{
    /**
     * @param  array<string, string>  $name  locale => text
     * @param  array<string, string>  $description  locale => text
     * @param  string  $default  in the stored format
     */
    public function __construct(
        public string $key,
        public string $group,
        public int $order,
        public SettingInputKindEnum $kind,
        public string $usedIn,
        public array $name,
        public array $description,
        public string $default,
        public bool $public = false,
        public bool $inUse = true,
        public bool $optional = false,
        public ?string $unit = null,
        public ?int $min = null,
        public ?int $max = null,
        public int $maxLength = 255,
        public bool $multiline = false,
        public bool $needsConfirmation = false,
        public ?string $icon = null,
    ) {}

    /** @param array<string, mixed> $entry */
    public static function fromConfig(array $entry, int $order): self
    {
        return new self(
            key: $entry['key'],
            group: $entry['group'],
            order: $order,
            kind: SettingInputKindEnum::from($entry['kind']),
            usedIn: $entry['used_in'],
            name: $entry['name'],
            description: $entry['description'],
            default: $entry['value'],
            public: $entry['public'] ?? false,
            inUse: $entry['in_use'] ?? true,
            optional: $entry['optional'] ?? false,
            unit: $entry['unit'] ?? null,
            min: $entry['min'] ?? null,
            max: $entry['max'] ?? null,
            maxLength: $entry['max_length'] ?? 255,
            multiline: $entry['multiline'] ?? false,
            needsConfirmation: $entry['needs_confirmation'] ?? false,
            icon: $entry['icon'] ?? null,
        );
    }
}
