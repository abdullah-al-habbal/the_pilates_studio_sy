<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

/**
 * Lifecycle of one person waiting for one class session.
 * WAITING and OFFERED are live; every other case is final and shown in the client's history.
 */
enum WaitlistEntryStatusEnum: string
{
    case WAITING = 'waiting';
    case OFFERED = 'offered';
    case BOOKED = 'booked';
    case BOOKED_BY_ADMIN = 'booked_by_admin';
    case BOOKED_DIRECTLY = 'booked_directly';
    case LEFT = 'left';
    case REMOVED = 'removed';
    case DECLINED = 'declined';
    case OFFER_EXPIRED = 'offer_expired';
    case SKIPPED_INELIGIBLE = 'skipped_ineligible';
    case CLOSED_NO_VACANCY = 'closed_no_vacancy';
    case CLOSED_SEAT_TO_OTHER = 'closed_seat_to_other';
    case CLOSED_SESSION_CANCELLED = 'closed_session_cancelled';
    case CLOSED_ACCOUNT = 'closed_account';

    /** @return list<self> */
    public static function live(): array
    {
        return [self::WAITING, self::OFFERED];
    }

    /** @return list<string> */
    public static function liveValues(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::live());
    }

    public function isLive(): bool
    {
        return in_array($this, self::live(), true);
    }

    public function getLabel(): string
    {
        return __('waitlist.statuses.' . $this->value);
    }
}
