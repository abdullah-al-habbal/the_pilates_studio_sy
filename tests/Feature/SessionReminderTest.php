<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingSessionStatusEnum;
use App\Models\Language;
use App\Models\User;
use App\Notifications\SessionReminderNotification;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Waitlist\WaitlistFixtures;
use Tests\TestCase;

final class SessionReminderTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-15 20:40:00'); // 23:40 in the studio
        Notification::fake();
    }

    private function withDevice(bool $allowed = true, ?string $token = 'device'): User
    {
        $user = $this->client();
        $user->settings()->updateOrCreate([], [
            'allow_notifications' => $allowed, 'fcm_token' => $token,
            'preferred_language_id' => Language::query()->value('id') ?? Language::factory()->create()->id,
        ]);

        return $user->fresh();
    }

    #[Test]
    public function the_hourly_reminder_reaches_each_client_once_across_midnight(): void
    {
        $soon = $this->classSessionAt(8, StudioTime::now()->addMinutes(50)); // 00:30 the next day
        $later = $this->classSessionAt(8, StudioTime::now()->addHours(3));
        [$coming, $cancelled, $silent, $noDevice, $tomorrow] = [$this->withDevice(), $this->withDevice(), $this->withDevice(false), $this->withDevice(token: null), $this->withDevice()];

        foreach ([$coming, $silent, $noDevice] as $user) {
            $this->reserve($soon, $user);
        }
        $this->reserve($soon, $cancelled)->update(['status' => BookingSessionStatusEnum::CANCELLED]);
        $this->reserve($later, $tomorrow);

        $this->artisan('sessions:send-reminders')->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan('sessions:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($coming, SessionReminderNotification::class, 1);
        Notification::assertCount(1);
    }

    #[Test]
    public function the_day_before_reminder_covers_the_whole_next_studio_day(): void
    {
        $first = $this->withDevice();
        $last = $this->withDevice();
        $after = $this->withDevice();
        $this->reserve($this->classSessionAt(8, StudioTime::now()->addDay()->setTime(0, 10)), $first);
        $this->reserve($this->classSessionAt(8, StudioTime::now()->addDay()->setTime(22, 0)), $last);
        $this->reserve($this->classSessionAt(8, StudioTime::now()->addDays(2)->setTime(9, 0)), $after);

        $this->artisan('sessions:remind-24h')->assertSuccessful();
        $this->artisan('sessions:remind-24h')->assertSuccessful();

        Notification::assertSentToTimes($first, SessionReminderNotification::class, 1);
        Notification::assertSentToTimes($last, SessionReminderNotification::class, 1);
        Notification::assertCount(2);
    }
}
