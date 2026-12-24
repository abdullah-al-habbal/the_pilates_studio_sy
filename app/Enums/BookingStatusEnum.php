<?php

// filePath: app/Enums/BookingStatusEnum.php

declare(strict_types=1);

namespace App\Enums;

enum BookingStatusEnum: string
{
    case ACTIVE = 'active';
    case EXHAUSTED = 'exhausted';
    case EXPIRED = 'expired';
    case CANCELLED = 'cancelled';
    case FROZEN = 'frozen';
    /** Purchased through the mobile API, money not yet confirmed by staff. Holds no credits and no revenue. */
    case PENDING_PAYMENT = 'pending_payment';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::ACTIVE => __('dashboard.resources.bookings.statuses.active'),
            self::EXHAUSTED => __('dashboard.resources.bookings.statuses.exhausted'),
            self::EXPIRED => __('dashboard.resources.bookings.statuses.expired'),
            self::CANCELLED => __('dashboard.resources.bookings.statuses.cancelled'),
            self::FROZEN => __('dashboard.resources.bookings.statuses.frozen'),
            self::PENDING_PAYMENT => __('dashboard.resources.bookings.statuses.pending_payment'),
        };
    }

    public function label(): string
    {
        return $this->getLabel() ?? $this->value;
    }

    public static function toArray(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value', 'value');
    }

    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
