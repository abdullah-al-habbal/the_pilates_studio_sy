<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceStatusEnum: string
{
    case ATTENDED = 'attended';
    case MISSED = 'missed';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::ATTENDED => __('dashboard.resources.booking_sessions.attendance.attended'),
            self::MISSED => __('dashboard.resources.booking_sessions.attendance.missed'),
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->all();
    }
}
