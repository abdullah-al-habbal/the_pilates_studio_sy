<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyCloseReasonEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Models\Classes;
use App\Models\WaitlistVacancy;
use App\Services\Waitlist\WaitlistService;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every live entry reaches a final status with a reason the client can read in their history.
 */
final class WaitlistSweepTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    #[Test]
    public function a_started_class_with_no_freed_seat_closes_as_no_vacancy(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->subMinutes(10));
        $entry = $this->waiting($session);

        $this->artisan('waitlist:process')->assertSuccessful();

        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_NO_VACANCY, $entry->refresh()->status);
        $this->assertNotNull($entry->resolved_at);
    }

    #[Test]
    public function a_started_class_where_a_seat_freed_closes_as_seat_to_other(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->subMinutes(10));
        $entry = $this->waiting($session);
        $vacancy = WaitlistVacancy::factory()->create(['class_session_id' => $session->id]);

        app(WaitlistService::class)->sweep();

        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_SEAT_TO_OTHER, $entry->refresh()->status);
        $this->assertSame(WaitlistVacancyStatusEnum::UNFILLED, $vacancy->refresh()->status);
        $this->assertSame(WaitlistVacancyCloseReasonEnum::SESSION_STARTED, $vacancy->close_reason);
    }

    #[Test]
    public function an_upcoming_class_is_left_alone(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session);
        $vacancy = WaitlistVacancy::factory()->create(['class_session_id' => $session->id]);

        app(WaitlistService::class)->sweep();

        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $entry->refresh()->status);
        $this->assertSame(WaitlistVacancyStatusEnum::OPEN, $vacancy->refresh()->status);
    }

    #[Test]
    public function cancelling_a_session_closes_its_waitlist_immediately(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session);
        $vacancy = WaitlistVacancy::factory()->create(['class_session_id' => $session->id]);

        $session->update(['status' => ClassSessionStatusEnum::CANCELLED->value]);

        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_SESSION_CANCELLED, $entry->refresh()->status);
        $this->assertSame(WaitlistVacancyStatusEnum::WITHDRAWN, $vacancy->refresh()->status);
        $this->assertSame(WaitlistVacancyCloseReasonEnum::SESSION_CANCELLED, $vacancy->close_reason);
    }

    #[Test]
    public function a_deactivated_class_is_closed_by_the_sweep(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session);
        Classes::withoutEvents(fn () => Classes::query()->whereKey($session->class_id)->update(['status' => ClassStatusEnum::INACTIVE->value]));

        app(WaitlistService::class)->sweep();

        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_SESSION_CANCELLED, $entry->refresh()->status);
    }

    #[Test]
    public function a_soft_deleted_session_is_closed_by_the_sweep(): void
    {
        $session = $this->classSessionAt(1);
        $entry = $this->waiting($session);
        $session->newQuery()->whereKey($session->id)->update(['deleted_at' => now()]);

        app(WaitlistService::class)->sweep();

        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_SESSION_CANCELLED, $entry->refresh()->status);
    }

    #[Test]
    public function entries_of_deactivated_or_deleted_accounts_are_closed(): void
    {
        $session = $this->fullSession();
        $deactivated = $this->client();
        $deleted = $this->client();
        $kept = $this->waiting($session);
        $a = $this->waiting($session, $deactivated);
        $b = $this->waiting($session, $deleted);
        $deactivated->update(['status' => UserStatusEnum::DEACTIVATED]);
        $deleted->delete();

        $result = app(WaitlistService::class)->sweep();

        $this->assertSame(2, $result['accounts']);
        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_ACCOUNT, $a->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_ACCOUNT, $b->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $kept->refresh()->status);
    }

    #[Test]
    public function a_second_sweep_changes_nothing(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->subMinutes(10));
        $this->waiting($session);

        $first = app(WaitlistService::class)->sweep();
        $second = app(WaitlistService::class)->sweep();

        $this->assertSame(1, $first['entries']);
        $this->assertSame(['sessions' => 0, 'entries' => 0, 'accounts' => 0, 'offers_expired' => 0, 'offers_sent' => 0], $second);
    }
}
