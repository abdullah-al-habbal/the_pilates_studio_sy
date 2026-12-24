<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations;

use App\Enums\AppSettings\SettingInputKindEnum as Kind;
use App\Models\AppSetting;
use App\Services\AppSetting\OpeningHours;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingDefinition;
use App\Services\AppSetting\SettingFields;
use App\Services\AppSetting\SettingRules;
use App\Services\AppSetting\SettingValueCodec;
use App\Support\Uploads\UploadLimit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;

/**
 * One setting in business terms, in the panel's language. `value` is the editable form, not the stored text.
 *
 * @property-read AppSetting $resource
 */
final class AppSettingResource extends JsonResource
{
    private const TEXTS = 'dashboard.operations_ui.settings.';

    public function toArray(Request $request): array
    {
        $setting = $this->resource;
        $definition = app(SettingCatalog::class)->find($setting->key);

        return [
            'id' => $setting->id,
            'key' => $setting->key,
            'versions' => app(SettingFields::class)->versions($setting),
            'name' => $setting->displayName(),
            'description' => $setting->description,
            'descriptions' => (object) $setting->getTranslations('description'),
            'group' => app(SettingCatalog::class)->groupOf($setting->key),
            'editable' => $definition !== null,
            'kind' => $definition?->kind->value,
            'value' => $definition === null ? null : app(SettingValueCodec::class)->decode($definition, $setting->value),
            'type' => $setting->type?->value,
            'created_at' => $setting->created_at?->toIso8601String(),
            'updated_at' => $setting->updated_at?->toIso8601String(),
            ...($definition === null ? [] : $this->presentation($definition, $setting)),
        ];
    }

    /** @return array<string, mixed> */
    private function presentation(SettingDefinition $definition, AppSetting $setting): array
    {
        return [
            'image_url' => $definition->kind === Kind::IMAGE && filled($setting->value)
                ? Storage::disk('public')->url($setting->value)
                : null,
            // Stored text that is not a valid value (an old or manual edit): shown as a problem, never replaced silently.
            'invalid_value' => app(SettingRules::class)->accepts($definition, $setting->value) ? null : $setting->value,
            'display' => $definition->kind === Kind::OPENING_HOURS ? OpeningHours::display($setting->value, app()->getLocale()) : null,
            'in_use' => $definition->inUse,
            'optional' => $definition->optional,
            'max_bytes' => $definition->kind === Kind::IMAGE ? UploadLimit::imageBytes() : null,
            'max_megabytes' => $definition->kind === Kind::IMAGE ? UploadLimit::imageMegabytes() : null,
            'used_in' => __(self::TEXTS . "used_in.{$definition->usedIn}"),
            'unit' => match ($definition->unit) {
                null => null,
                'base_currency' => strtoupper((string) config('currency.base_currency')),
                default => __(self::TEXTS . "units.{$definition->unit}"),
            },
            'min' => $definition->min,
            'max' => $definition->max,
            'max_length' => $definition->maxLength,
            'multiline' => $definition->multiline,
            'hint' => $this->optionalText("hints.{$definition->key}") ?? $this->optionalText("hints.{$definition->kind->value}"),
            'on_text' => $this->optionalText("states.{$definition->key}.on"),
            'off_text' => $this->optionalText("states.{$definition->key}.off"),
            'needs_confirmation' => $definition->needsConfirmation,
            'warning' => $this->optionalText("warnings.{$definition->key}"),
        ];
    }

    private function optionalText(string $key): ?string
    {
        return Lang::has(self::TEXTS . $key) ? __(self::TEXTS . $key) : null;
    }
}
