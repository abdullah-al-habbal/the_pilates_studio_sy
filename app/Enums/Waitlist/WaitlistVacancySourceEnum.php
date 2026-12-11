<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

enum WaitlistVacancySourceEnum: string
{
    case CANCELLATION = 'cancellation';
    case CAPACITY_RAISE = 'capacity_raise';
    case RESERVATION_DELETED = 'reservation_deleted';
}
