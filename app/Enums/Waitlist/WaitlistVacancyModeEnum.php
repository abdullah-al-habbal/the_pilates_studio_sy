<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

/**
 * AUTO: enough time before the class to offer the seat to each waiting client in turn.
 * URGENT: too little time, so the admins are alerted to fill the seat by hand.
 */
enum WaitlistVacancyModeEnum: string
{
    case AUTO = 'auto';
    case URGENT = 'urgent';
}
