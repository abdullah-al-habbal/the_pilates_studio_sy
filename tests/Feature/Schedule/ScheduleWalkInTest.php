<?php

declare(strict_types=1);

namespace Tests\Feature\Schedule;

use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Models\AppSetting;
use App\Models\Currency;
use App\Models\Language;
use App\Models\User;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Waitlist\WaitlistFixtures;
use Tests\TestCase;

/**
 * Walk-ins are bookings: both the "existing member" and "new member" paths must follow the
 * session lifecycle, and the scheduler must not offer operations on a deactivated class.
 */
final class ScheduleWalkInTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);

        Currency::query()->firstOrCreate(
            ['code' => strtoupper((string) config('currency.base_currency'))],
            [
                'name' => ['en' => 'US Dollar', 'ar' => 'دولار أمريكي'],
                'symbol' => '$',
                'decimal_places' => 2,
                'exchange_rate' => 1.0,
                'is_active' => true,
            ],
        );

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    #[Test]
    public function existing_walk_ins_are_refused_when_the_class_is_inactive(): void
    {
        $session = $this->classSessionAt(8, null, ['status' => ClassStatusEnum::INACTIVE->value]);
        $client = $this->client();

        $this->postJson("/admin/operations/schedule/{$session->id}/walk-ins", [
            'user_ids' => [$client->id],
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.session.0', __('dashboard.operations_ui.schedule.errors.class_inactive'));

        $this->assertDatabaseMissing('booking_sessions', [
            'class_session_id' => $session->id,
            'status' => 'reserved',
        ]);
    }

    #[Test]
    public function new_walk_ins_are_refused_when_the_class_is_inactive(): void
    {
        $session = $this->classSessionAt(8, null, ['status' => ClassStatusEnum::INACTIVE->value]);
        $phone = '0999000111';

        $this->postJson("/admin/operations/schedule/{$session->id}/walk-ins/new", [
            'fullname' => 'Walk In',
            'phone_number' => $phone,
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.session.0', __('dashboard.operations_ui.schedule.errors.class_inactive'));

        $this->assertDatabaseMissing('users', ['phone_number' => $phone]);
        $this->assertDatabaseMissing('booking_sessions', [
            'class_session_id' => $session->id,
            'status' => 'reserved',
        ]);
    }

    #[Test]
    public function existing_walk_ins_are_refused_on_a_cancelled_session(): void
    {
        $session = $this->classSessionAt(8);
        $session->update(['status' => ClassSessionStatusEnum::CANCELLED->value]);

        $this->postJson("/admin/operations/schedule/{$session->id}/walk-ins", [
            'user_ids' => [$this->client()->id],
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.session.0', __('dashboard.operations_ui.schedule.errors.session_not_scheduled'));
    }

    #[Test]
    public function existing_walk_ins_are_refused_when_the_session_is_full(): void
    {
        $session = $this->classSessionAt(1);
        $this->reserve($session);

        $this->postJson("/admin/operations/schedule/{$session->id}/walk-ins", [
            'user_ids' => [$this->client()->id],
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.user_ids.0', __('dashboard.operations_ui.schedule.errors.not_enough_spots', [
                'available' => 0,
                'requested' => 1,
            ]));
    }

    #[Test]
    public function existing_walk_ins_still_work_on_an_active_class(): void
    {
        $session = $this->classSessionAt(2);
        $client = $this->client();
        $booking = $client->activeCreditBooking()->firstOrFail();

        $this->postJson("/admin/operations/schedule/{$session->id}/walk-ins", [
            'user_ids' => [$client->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.added', [['id' => $client->id, 'name' => $client->fullname]])
            ->assertJsonPath('data.refused', []);

        $this->assertDatabaseHas('booking_sessions', [
            'booking_id' => $booking->id,
            'class_session_id' => $session->id,
            'status' => 'reserved',
        ]);
    }

    #[Test]
    public function new_walk_ins_still_work_on_an_active_class(): void
    {
        $session = $this->classSessionAt(2);
        $phone = '0999000222';

        $this->postJson("/admin/operations/schedule/{$session->id}/walk-ins/new", [
            'fullname' => 'Walk In',
            'phone_number' => $phone,
        ])->assertCreated();

        $user = User::query()->where('phone_number', $phone)->firstOrFail();

        $this->assertDatabaseHas('booking_sessions', [
            'class_session_id' => $session->id,
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('bookings', [
            'user_id' => $user->id,
            'status' => 'active',
        ]);
    }

    #[Test]
    public function the_schedule_hides_sessions_of_an_inactive_class(): void
    {
        $active = $this->classSessionAt(2);
        $inactive = $this->classSessionAt(2, null, ['status' => ClassStatusEnum::INACTIVE->value]);
        $date = $active->date->format('Y-m-d');

        $listed = $this->getJson("/admin/operations/schedule?date={$date}&page=1&per_page=10")
            ->assertOk();

        $ids = collect($listed->json('data'))->pluck('id')->all();
        $this->assertContains($active->id, $ids);
        $this->assertNotContains($inactive->id, $ids);
    }

    #[Test]
    public function the_calendar_marks_ignore_dates_where_every_class_is_inactive(): void
    {
        $inactive = $this->classSessionAt(
            2,
            StudioTime::now()->addWeek()->addDays(2)->setTime(16, 0),
            ['status' => ClassStatusEnum::INACTIVE->value],
        );

        $days = $this->getJson('/admin/operations/schedule/days'
            . '?from=' . $inactive->date->subDays(3)->toDateString()
            . '&until=' . $inactive->date->addDays(3)->toDateString())
            ->assertOk();

        $this->assertNotContains($inactive->date->format('Y-m-d'), $days->json('data'));
    }

    private function newWalkIn(string $phone): TestResponse
    {
        return $this->postJson("/admin/operations/schedule/{$this->classSessionAt(2)->id}/walk-ins/new", [
            'fullname' => 'Walk In',
            'phone_number' => $phone,
        ]);
    }

    #[Test]
    public function a_walk_in_pays_the_configured_price_and_a_stored_decimal_is_cut(): void
    {
        foreach (['0999000301' => ['25', 25], '0999000302' => ['16.5', 16]] as $phone => [$stored, $price]) {
            AppSetting::query()->updateOrCreate(['key' => 'walk_in_price'], ['value' => $stored, 'type' => 'number']);

            $this->newWalkIn((string) $phone)->assertCreated();

            $booking = User::query()->where('phone_number', $phone)->firstOrFail()->bookings()->sole();
            $this->assertSame($price, (int) $booking->package->getPriceForCurrency($booking->currency_id));
        }
    }

    #[Test]
    public function a_walk_in_is_stopped_when_the_stored_price_is_not_a_positive_number(): void
    {
        foreach (['-5', '0', 'free', ''] as $index => $stored) {
            AppSetting::query()->updateOrCreate(['key' => 'walk_in_price'], ['value' => $stored, 'type' => 'number']);

            $this->newWalkIn("099900040{$index}")
                ->assertUnprocessable()
                ->assertJsonPath('errors.user_id.0', __('dashboard.operations_ui.errors.walk_in_price_invalid'));
        }

        $this->assertDatabaseMissing('users', ['fullname' => 'Walk In']);
        $this->assertDatabaseCount('bookings', 0);
    }
}
