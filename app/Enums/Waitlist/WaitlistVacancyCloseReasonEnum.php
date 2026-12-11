<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

enum WaitlistVacancyCloseReasonEnum: string
{
    case SESSION_STARTED = 'session_started';
    case SESSION_CANCELLED = 'session_cancelled';
    case CAPACITY_REDUCED = 'capacity_reduced';
    case LIST_EXHAUSTED = 'list_exhausted';
}
