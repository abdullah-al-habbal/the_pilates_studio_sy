<?php

declare(strict_types=1);

namespace App\Enums\AppSettings;

/** What a setting holds: decides its editor, its validation (SettingRules) and its stored type. */
enum SettingInputKindEnum: string
{
    case EMAIL = 'email';
    case PHONE = 'phone';
    case LINK_PREFIX = 'link_prefix';
    case LOCALIZED_TEXT = 'localized_text';
    case OPENING_HOURS = 'opening_hours';
    case NUMBER = 'number';
    case TOGGLE = 'toggle';
    case IMAGE = 'image';
    case COLOR = 'color';
    case SOCIAL_LINK = 'social_link';

    /** The `type` column. Social links hold JSON but are typed `string`: their readers decode them. */
    public function storageType(): AppSettingTypeEnum
    {
        return match ($this) {
            self::LOCALIZED_TEXT => AppSettingTypeEnum::JSON,
            self::NUMBER => AppSettingTypeEnum::NUMBER,
            self::TOGGLE => AppSettingTypeEnum::BOOLEAN,
            self::IMAGE => AppSettingTypeEnum::IMAGE,
            self::COLOR => AppSettingTypeEnum::HEX_COLOR,
            default => AppSettingTypeEnum::STRING,
        };
    }
}
