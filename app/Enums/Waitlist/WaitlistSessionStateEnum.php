<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

/**
 * Whether a class session's waitlist takes new clients right now, and why not.
 *
 * Checked in this order (the first that applies wins): CANCELLED, CLASS_INACTIVE, STARTED,
 * NO_CAPACITY, FREE_SPOTS, JOIN_WINDOW_CLOSED, OPEN. Only OPEN accepts a new entry.
 * The waitlist itself is always on; there is no switch.
 */
enum WaitlistSessionStateEnum: string
{
    /** Full, upcoming and running: clients can join. */
    case OPEN = 'open';

    /** Not full yet: book the client directly instead. */
    case FREE_SPOTS = 'free_spots';

    /** The class has started or is over. */
    case STARTED = 'started';

    /** The session was cancelled or deleted. */
    case CANCELLED = 'cancelled';

    /** The class behind the session is deleted or deactivated. */
    case CLASS_INACTIVE = 'class_inactive';

    /** The session has no seats at all (capacity 0). */
    case NO_CAPACITY = 'no_capacity';

    /** Inside the 24h cancellation window while `waitlist_allow_inside_cancellation_window` is off (Q7). */
    case JOIN_WINDOW_CLOSED = 'join_window_closed';

    public function acceptsJoins(): bool
    {
        return $this === self::OPEN;
    }

    /**
     * Text for the client or the admin, in the current locale.
     *
     * @param  int  $freeSpots  seats still free (FREE_SPOTS)
     * @param  int  $waiting  clients still in the queue (FREE_SPOTS: they come before a direct booking)
     */
    public function message(int $freeSpots = 0, int $waiting = 0): string
    {
        if ($this === self::FREE_SPOTS && $waiting > 0) {
            return trans_choice('waitlist.states.free_spots_with_queue', $freeSpots, ['count' => $freeSpots, 'waiting' => $waiting]);
        }

        return trans_choice('waitlist.states.' . $this->value, $freeSpots, ['count' => $freeSpots]);
    }
}
