<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations;

use App\Enums\AppSettings\SettingInputKindEnum as Kind;
use App\Models\AppSettingAudit;
use App\Services\AppSetting\OpeningHours;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingDefinition;
use App\Services\AppSetting\SettingValueCodec;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One change in words: never stored JSON, true/false or a file path.
 *
 * @property-read AppSettingAudit $resource
 */
final class AppSettingAuditResource extends JsonResource
{
    private const TEXTS = 'dashboard.operations_ui.settings.';

    public function toArray(Request $request): array
    {
        $audit = $this->resource;
        $definition = app(SettingCatalog::class)->find($audit->setting_key);

        return [
            'id' => $audit->id,
            'changed_at' => $audit->changed_at->toIso8601String(),
            'changed_by' => $audit->changedBy?->fullname,
            'changes' => array_map(fn (string $field): array => [
                'field' => $field,
                'label' => __(self::TEXTS . "fields.{$field}"),
                'old' => $this->words($definition, $field, $audit->old_values[$field] ?? ''),
                'new' => $this->words($definition, $field, $audit->new_values[$field]),
            ], array_keys($audit->new_values)),
        ];
    }

    private function words(?SettingDefinition $definition, string $field, string $stored): string
    {
        $codec = app(SettingValueCodec::class);

        $text = $field !== 'value' || $definition === null ? $stored : match ($definition->kind) {
            Kind::TOGGLE => match ($codec->decode($definition, $stored)) {
                true => __(self::TEXTS . 'on'),
                false => __(self::TEXTS . 'off'),
                default => $stored,
            },
            Kind::SOCIAL_LINK => $codec->decode($definition, $stored) ?? $stored,
            Kind::OPENING_HOURS => OpeningHours::display($stored, app()->getLocale()),
            Kind::IMAGE => $stored === '' ? '' : __(self::TEXTS . 'history_image', ['name' => basename($stored)]),
            default => $stored,
        };

        return $text === '' ? __(self::TEXTS . 'not_set') : $text;
    }
}
