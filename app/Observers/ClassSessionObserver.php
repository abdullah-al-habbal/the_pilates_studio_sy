<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ClassSessionStatusEnum;
use App\Models\ClassSession;
use App\Services\Waitlist\WaitlistService;
use InvalidArgumentException;

final class ClassSessionObserver
{
    public function __construct(
        private readonly WaitlistService $waitlist,
    ) {}

    public function deleting(ClassSession $session): void
    {
        if ($session->bookingSessions()->exists()) {
            throw new InvalidArgumentException(
                'Cannot delete this session: a customer has booked it. Cancel the booking first.',
            );
        }
    }

    /**
     * A cancelled session closes its waitlist at once, so no later sweep tick or offer reaches it.
     * Bulk deletes (ClassesObserver) and class deactivation skip model events; the sweep covers them.
     */
    public function updated(ClassSession $session): void
    {
        if ($session->wasChanged('status') && $session->status === ClassSessionStatusEnum::CANCELLED) {
            $this->waitlist->closeForCancelledSession($session->id);
        }
    }

    public function deleted(ClassSession $session): void
    {
        $this->waitlist->closeForCancelledSession($session->id);
    }
}
