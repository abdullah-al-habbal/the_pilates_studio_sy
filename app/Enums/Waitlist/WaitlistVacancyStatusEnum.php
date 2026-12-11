<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

/**
 * One seat that became free while people were waiting for the session.
 */
enum WaitlistVacancyStatusEnum: string
{
    case OPEN = 'open';
    case FILLED = 'filled';
    case UNFILLED = 'unfilled';
    case WITHDRAWN = 'withdrawn';
}
