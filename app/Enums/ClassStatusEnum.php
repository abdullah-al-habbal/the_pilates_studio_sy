<?php

namespace App\Enums;

enum ClassStatusEnum: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::ACTIVE => __('dashboard.resources.classes.statuses.active'),
            self::INACTIVE => __('dashboard.resources.classes.statuses.inactive'),
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
