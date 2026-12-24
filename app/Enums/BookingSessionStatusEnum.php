<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Tracks the reservation lifecycle only.
 * Attendance is tracked separately via AttendanceStatusEnum on the same model.
 */
enum BookingSessionStatusEnum: string
{
    case RESERVED = 'reserved';
    case CANCELLED = 'cancelled';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::RESERVED => __('dashboard.resources.booking_sessions.statuses.reserved'),
            self::CANCELLED => __('dashboard.resources.booking_sessions.statuses.cancelled'),
        };
    }

    public static function toArray(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->all();
    }
}
