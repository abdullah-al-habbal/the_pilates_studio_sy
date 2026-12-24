<?php

declare(strict_types=1);

namespace App\Enums\AppSettings;

enum AppSettingTypeEnum: string
{
    case STRING = 'string';
    case BOOLEAN = 'boolean';
    case NUMBER = 'number';
    case IMAGE = 'image';
    case JSON = 'json';
    case HEX_COLOR = 'hex_color';
}
