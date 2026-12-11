<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Services\Waitlist\WaitlistTimingService;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * required = (eligible waiting × response minutes) + travel buffer; AUTO only when strictly more
 * time is left than required.
 */
final class WaitlistTimingTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    #[Test]
    public function the_required_time_follows_the_admin_settings(): void
    {
        $this->setting('waitlist_response_minutes', '15');
        $this->setting('waitlist_travel_buffer_minutes', '45');
        $timing = app(WaitlistTimingService::class);

        // The QA example: 6 waiting × 30 + 60 = 240 with the defaults; here 6 × 15 + 45.
        $this->assertSame(135, $timing->requiredMinutes(6));
        $this->assertSame(45, $timing->requiredMinutes(0));
    }

    #[Test]
    public function the_qa_example_switches_at_four_hours(): void
    {
        $timing = app(WaitlistTimingService::class);
        $now = StudioTime::now()->setTime(8, 0);

        $earlier = $this->classSessionAt(1, $now->addMinutes(241));
        $exact = $this->classSessionAt(1, $now->addMinutes(240));

        $this->assertSame(WaitlistVacancyModeEnum::AUTO, $timing->modeFor($earlier, 6, $now));
        $this->assertSame(WaitlistVacancyModeEnum::URGENT, $timing->modeFor($exact, 6, $now));
    }

    #[Test]
    public function an_offer_deadline_never_runs_into_the_travel_buffer(): void
    {
        $timing = app(WaitlistTimingService::class);
        $now = StudioTime::now()->setTime(8, 0);

        $far = $this->classSessionAt(1, $now->addHours(5));
        $near = $this->classSessionAt(1, $now->addMinutes(80));

        $this->assertEquals($now->addMinutes(30), $timing->offerExpiresAt($far, $now));
        $this->assertEquals($now->addMinutes(20), $timing->offerExpiresAt($near, $now));
    }
}
