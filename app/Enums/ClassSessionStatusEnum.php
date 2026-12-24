<?php

namespace App\Enums;

enum ClassSessionStatusEnum: string
{
    case SCHEDULED = 'scheduled';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::SCHEDULED => __('dashboard.resources.class_sessions.statuses.scheduled'),
            self::COMPLETED => __('dashboard.resources.class_sessions.statuses.completed'),
            self::CANCELLED => __('dashboard.resources.class_sessions.statuses.cancelled'),
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
