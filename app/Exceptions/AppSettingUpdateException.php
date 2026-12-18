<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\AppSetting;
use RuntimeException;

/** An app setting could not be changed. Carries a stable machine code for the UI. */
final class AppSettingUpdateException extends RuntimeException
{
    public const CONFLICT = 'SETTING_CONFLICT';
    public const READ_ONLY = 'SETTING_READ_ONLY';

    /** @param list<string> $fields the fields someone else changed (SettingFields) */
    private function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly AppSetting $setting,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    /** @param list<string> $fields */
    public static function conflict(AppSetting $current, array $fields): self
    {
        $names = array_map(fn (string $field): string => __("dashboard.operations_ui.settings.fields.{$field}"), $fields);

        return new self(
            self::CONFLICT,
            __('dashboard.operations_ui.settings.errors.conflict', ['fields' => implode(app()->getLocale() === 'ar' ? '، ' : ', ', $names)]),
            $current,
            $fields,
        );
    }

    public static function readOnly(AppSetting $setting): self
    {
        return new self(self::READ_ONLY, __('dashboard.operations_ui.settings.errors.read_only'), $setting);
    }
}
