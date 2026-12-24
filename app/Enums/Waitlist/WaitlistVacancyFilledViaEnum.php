<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

/**
 * How an open vacancy was taken. Stored in waitlist_vacancies.filled_via.
 */
enum WaitlistVacancyFilledViaEnum: string
{
    /** A client claimed a waitlist offer (offer engine, waiting on QA). */
    case WAITLIST_CLAIM = 'waitlist_claim';

    /** Staff reserved the seat (operation panel, scheduler batch, walk-in). */
    case ADMIN_ASSIGN = 'admin_assign';

    /** A client booked the seat through the normal booking flow. */
    case PUBLIC_BOOKING = 'public_booking';
}
