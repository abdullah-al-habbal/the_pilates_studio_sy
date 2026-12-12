<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Models\AppNotification;
use App\Models\AppSetting;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WaitlistOffer;
use App\Models\WaitlistVacancy;
use App\Services\Waitlist\WaitlistService;
use Database\Seeders\WaitlistQaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class WaitlistQaSeederTest extends TestCase
{
    use RefreshDatabase;

    private function counts(): array
    {
        return [
            'users' => User::query()->count(),
            'entries' => WaitlistEntry::query()->count(),
            'offers' => WaitlistOffer::query()->count(),
            'vacancies' => WaitlistVacancy::query()->count(),
            'notifications' => AppNotification::query()->count(),
        ];
    }

    #[Test]
    public function it_seeds_every_scenario_and_a_second_run_changes_nothing(): void
    {
        $this->seed(WaitlistQaSeeder::class);
        $first = $this->counts();
        $this->seed(WaitlistQaSeeder::class);

        $this->assertSame($first, $this->counts());
        $this->assertGreaterThan(0, WaitlistEntry::query()->where('status', 'offered')->count());
        $this->assertSame(1, WaitlistOffer::query()->where('status', 'pending')->count());
        foreach (['offer_expired', 'declined', 'left', 'booked', 'booked_by_admin', 'removed', 'closed_no_vacancy', 'closed_seat_to_other', 'skipped_ineligible'] as $status) {
            $this->assertTrue(WaitlistEntry::query()->where('status', $status)->exists(), $status);
        }
        foreach (['expired', 'declined', 'withdrawn'] as $status) {
            $this->assertTrue(WaitlistOffer::query()->where('status', $status)->exists(), $status);
        }
        $this->assertTrue(WaitlistVacancy::query()->where('mode', 'urgent')->exists());
        $this->assertSame(6, AppNotification::query()->where('type', 'like', 'waitlist_%')->count());
    }

    #[Test]
    public function the_scenarios_produce_the_expected_blockers(): void
    {
        AppSetting::query()->where('key', 'waitlist_allow_inside_cancellation_window')->update(['value' => '0']);
        $this->seed(WaitlistQaSeeder::class);
        $service = app(WaitlistService::class);
        $blockerFor = function (string $key, string $label) use ($service): ?string {
            $session = ClassSession::query()->whereHas('class', fn ($q) => $q->where('title->en', '[QA-WL] ' . $label))->firstOrFail();
            $user = User::query()->where('email', "qa.waitlist.{$key}@example.test")->firstOrFail();

            return $service->sessionCards([$session->refresh()], $user->id)[$session->id]['join_blocker'];
        };

        $this->assertSame('waitlist_full', $blockerFor('newcomer', 'waitlist full'));
        $this->assertSame('time_conflict', $blockerFor('switch', 'conflict B (overlaps A)'));
        $this->assertSame('no_credits', $blockerFor('nocredits', 'normal queue'));
        $this->assertSame('frozen', $blockerFor('frozen', 'normal queue'));
        $this->assertSame('not_customer', $blockerFor('staff', 'normal queue'));
        $this->assertSame('limit_reached', $blockerFor('limit', 'normal queue'));
        $this->assertSame('join_window_closed', $blockerFor('newcomer', 'join window closed'));
    }

    #[Test]
    public function it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        (new WaitlistQaSeeder)->run();
    }
}
