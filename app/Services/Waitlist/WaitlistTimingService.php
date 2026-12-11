<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Models\ClassSession;
use App\Support\Time\StudioTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Decides whether a freed seat can go through automatic offers or needs the admins.
 *
 *   required = (eligible waiting clients × response minutes) + travel buffer
 *   AUTO   when the minutes left before the class start are more than required
 *   URGENT otherwise
 */
final readonly class WaitlistTimingService
{
    public function __construct(
        private WaitlistSettings $settings,
    ) {}

    public function requiredMinutes(int $eligibleWaiting): int
    {
        return max(0, $eligibleWaiting) * $this->settings->responseMinutes()
            + $this->settings->travelBufferMinutes();
    }

    /** Whole minutes from now to the class start; null when the start time is unreadable. */
    public function minutesUntilStart(ClassSession $session, ?CarbonInterface $now = null): ?int
    {
        $startsAt = $session->startsAt();

        if ($startsAt === null) {
            return null;
        }

        return (int) floor(($startsAt->getTimestamp() - ($now ?? StudioTime::now())->getTimestamp()) / 60);
    }

    public function modeFor(ClassSession $session, int $eligibleWaiting, ?CarbonInterface $now = null): WaitlistVacancyModeEnum
    {
        $minutesLeft = $this->minutesUntilStart($session, $now);

        return $minutesLeft !== null && $minutesLeft > $this->requiredMinutes($eligibleWaiting)
            ? WaitlistVacancyModeEnum::AUTO
            : WaitlistVacancyModeEnum::URGENT;
    }

    /**
     * Deadline for one offer: the response window, cut short so the client can still reach the class.
     */
    public function offerExpiresAt(ClassSession $session, ?CarbonInterface $now = null): ?CarbonImmutable
    {
        $now = CarbonImmutable::instance($now ?? StudioTime::now());
        $startsAt = $session->startsAt();

        if ($startsAt === null) {
            return null;
        }

        $byResponse = $now->addMinutes($this->settings->responseMinutes());
        $byTravel = $startsAt->subMinutes($this->settings->travelBufferMinutes());

        return $byResponse->lessThan($byTravel) ? $byResponse : $byTravel;
    }
}
