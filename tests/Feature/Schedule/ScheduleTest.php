<?php

declare(strict_types=1);

namespace Tests\Feature\Schedule;

use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Enums\UserRoleEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\Currency;
use App\Models\Language;
use App\Models\User;
use App\Services\BookingSession\BookingSessionService;
use App\Support\Time\StudioTime;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Waitlist\WaitlistFixtures;
use Tests\TestCase;

/** The Schedule screen of the Operation Panel: the classes of a day, one class, who can be added. */
final class ScheduleTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private const URL = '/admin/operations/schedule';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        Currency::factory()->create(['code' => strtoupper((string) config('currency.base_currency')), 'exchange_rate' => 1, 'is_active' => true]);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    /** @return list<int> */
    private function people(ClassSession $session, string $for, string $query = ''): array
    {
        return collect($this->getJson(self::URL . "/{$session->id}/people?for={$for}{$query}")->assertOk()->json('data'))->pluck('id')->all();
    }

    #[Test]
    public function without_a_day_it_is_today_on_the_studio_clock(): void
    {
        // 22:30 in London is already the 16th in Damascus.
        $this->travelTo('2026-03-15 22:30:00');
        $yesterday = $this->classSessionAt(3, StudioTime::at('2026-03-15', '18:00'));
        $today = $this->classSessionAt(3, StudioTime::at('2026-03-16', '18:00'));

        $answer = $this->getJson(self::URL)->assertOk();

        $this->assertSame([$today->id], $answer->json('data.*.id'));
        $this->assertSame(['date' => '2026-03-16'], $answer->json('meta.chosen'));
        $chosen = $this->getJson(self::URL . '?date=2026-03-15')->assertOk();
        $this->assertSame([$yesterday->id], $chosen->json('data.*.id'));
        $this->assertNull($chosen->json('meta.chosen'));
    }

    #[Test]
    public function classes_at_the_same_time_are_each_on_one_page_only(): void
    {
        $at = StudioTime::now()->addDays(2)->setTime(9, 0);
        $ids = collect(range(1, 5))->map(fn () => $this->classSessionAt(2, $at)->id)->all();
        $page = fn (int $number): array => $this->getJson(self::URL . "?date={$at->toDateString()}&per_page=2&page={$number}")->assertOk()->json();

        $this->assertSame($ids, collect(range(1, 3))->flatMap(fn (int $number) => array_column($page($number)['data'], 'id'))->all());
        $this->assertSame(['total' => 5, 'count' => 0, 'per_page' => 2, 'current_page' => 9, 'total_pages' => 3], $page(9)['meta']['pagination']);
    }

    #[Test]
    public function a_class_says_how_full_it_is(): void
    {
        $session = $this->classSessionAt(4, StudioTime::now()->subMinutes(10));
        [$came, , $gone] = [$this->reserve($session), $this->reserve($session), $this->reserve($session)];
        $came->update(['attendance_status' => 'attended', 'attended_at' => now()]);
        $gone->update(['status' => 'cancelled', 'attendance_status' => 'attended']);
        $this->waiting($session);

        $expected = ['capacity' => 4, 'reserved' => 2, 'attended' => 1, 'free_spots' => 2, 'fill_pct' => 50, 'waitlist_count' => 1, 'duration_minutes' => 60];
        $listed = $this->getJson(self::URL . "?date={$session->date->toDateString()}")->assertOk()->json('data.0');
        $shown = $this->getJson(self::URL . "/{$session->id}")->assertOk()->json('data');

        $this->assertEquals($expected, array_intersect_key($listed, $expected));
        $this->assertEquals($expected, array_intersect_key($shown, $expected));
        $this->assertCount(2, $shown['seats']);
        $this->assertSame([4, true, true], [$shown['seats'][0]['credits'], $shown['takes_place'], $shown['check_in_open']]);
    }

    #[Test]
    public function a_class_that_does_not_take_place_says_so_and_keeps_its_name(): void
    {
        $cancelled = $this->classSessionAt(4);
        $cancelled->update(['status' => ClassSessionStatusEnum::CANCELLED]);
        $inactive = $this->classSessionAt(4, null, ['status' => ClassStatusEnum::INACTIVE->value]);
        $deleted = $this->classSessionAt(4);
        $deleted->class()->update(['deleted_at' => now()]);

        foreach ([$cancelled, $inactive, $deleted] as $session) {
            $shown = $this->getJson(self::URL . "/{$session->id}")->assertOk()->json('data');
            $this->assertFalse($shown['takes_place']);
            $this->assertNotEmpty($shown['title']);
        }
    }

    #[Test]
    public function the_calendar_marks_days_and_not_the_ones_before_them(): void
    {
        $this->classSessionAt(2, StudioTime::at('2026-11-10', '00:30'));
        $this->classSessionAt(2, StudioTime::at('2026-11-10', '23:00'));
        $this->classSessionAt(2, StudioTime::at('2026-12-01', '09:00'));

        $this->getJson(self::URL . '/days?from=2026-10-26&until=2026-12-06')->assertOk()->assertJsonPath('data', ['2026-11-10', '2026-12-01']);
        $this->getJson(self::URL . '/days?from=2026-11-10&until=2026-11-09')->assertUnprocessable();
        // However much is asked for, two months are read.
        $this->getJson(self::URL . '/days?from=2026-01-01&until=2030-01-01')->assertOk()->assertJsonPath('data', []);
    }

    #[Test]
    public function walk_ins_are_searched_by_the_server_a_page_at_a_time(): void
    {
        $session = $this->classSessionAt(6);
        [$booked, $cancelled, $free] = [$this->client(), $this->client(), $this->client()];
        $free->update(['fullname' => 'أحمد العلي', 'phone_number' => '0999123456']);
        $this->reserve($session, $booked);
        $this->reserve($session, $cancelled)->update(['status' => 'cancelled']);

        $this->assertEqualsCanonicalizing([$cancelled->id, $free->id], $this->people($session, 'walkin'));
        $this->assertSame([$free->id], $this->people($session, 'walkin', '&search=' . urlencode('احمد')));
        $this->assertSame([$free->id], $this->people($session, 'walkin', '&search=9123'));
        $this->assertCount(1, $this->people($session, 'walkin', '&per_page=1&page=2'));
        $this->getJson(self::URL . "/{$session->id}/people")->assertUnprocessable();
        $this->getJson(self::URL . '/999999/people?for=walkin')->assertNotFound();
    }

    #[Test]
    public function the_capacity_never_falls_below_the_reserved_seats(): void
    {
        $session = $this->fullSession(3);
        $change = fn (array $body) => $this->postJson(self::URL . "/{$session->id}/capacity", $body + ['reason' => 'Room']);

        $change(['capacity' => 2])->assertUnprocessable()->assertJsonPath('errors.capacity.0', __('dashboard.operations_ui.schedule.errors.capacity_reserved', ['count' => 3]));
        $change(['capacity' => 5, 'current' => 3])->assertOk();
        // Somebody else had it open since before that.
        $change(['capacity' => 4, 'current' => 3])->assertUnprocessable()->assertJsonPath('errors.capacity.0', __('dashboard.operations_ui.schedule.errors.capacity_changed', ['count' => 5]));

        $this->assertSame(5, $session->fresh()->total_spots);
        $this->postJson(self::URL . '/999999/capacity', ['capacity' => 5, 'reason' => 'Room'])->assertNotFound();
    }

    #[Test]
    public function what_somebody_recorded_is_not_turned_around_by_an_older_list(): void
    {
        $session = $this->classSessionAt(4, StudioTime::now()->subMinutes(10));
        $seat = $this->reserve($session);
        $mark = fn (string $status, ?int $class = null) => $this->postJson(self::URL . '/' . ($class ?? $session->id) . "/attendance/{$seat->id}", ['status' => $status]);

        $mark('attended')->assertOk();
        $mark('attended')->assertOk();
        $mark('missed')->assertUnprocessable()->assertJsonPath('message', __('dashboard.operations_ui.schedule.errors.already_recorded', ['status' => 'Attended']));
        $mark('attended', $this->classSessionAt(2)->id)->assertUnprocessable();

        $this->assertTrue($seat->fresh()->isAttended());
        $this->postJson(self::URL . "/{$session->id}/attendance/999999", ['status' => 'missed'])->assertNotFound();
    }

    #[Test]
    public function who_could_not_be_added_is_named_with_the_reason(): void
    {
        $session = $this->classSessionAt(5);
        $fine = $this->client();
        // Active and unexpired, but nothing left to spend: the database allows no second one beside it.
        $blocked = $this->client(3, ['remaining_credits' => 0]);
        $blocking = Booking::query()->where('user_id', $blocked->id)->sole();
        $this->partialMock(BookingSessionService::class, function ($mock) use ($fine, $blocked): void {
            $mock->shouldReceive('oneTimeAttend')->withArgs(fn (int $id) => $id === $fine->id)->andReturnNull();
            $mock->shouldReceive('oneTimeAttend')->withArgs(fn (int $id) => $id === $blocked->id)->andThrow(new \RuntimeException('SQLSTATE[42S02] secret'));
        });

        $answer = $this->postJson(self::URL . "/{$session->id}/walk-ins", ['user_ids' => [$fine->id, $blocked->id, $fine->id]])->assertOk();

        $this->assertSame([['id' => $fine->id, 'name' => $fine->fullname]], $answer->json('data.added'));
        $this->assertSame([['id' => $blocked->id, 'name' => $blocked->fullname, 'reason' => __('dashboard.operations_ui.records.errors.failed')]], $answer->json('data.refused'));
        $this->assertNotNull($blocking);
        $only = $this->postJson(self::URL . "/{$session->id}/walk-ins", ['user_ids' => [$blocked->id]])->assertUnprocessable();
        $this->assertStringContainsString($blocked->fullname, $only->json('errors.user_ids.0'));
        $this->assertStringNotContainsString('SQLSTATE', $only->content());
    }

    #[Test]
    public function after_a_deadlock_nobody_is_reported_as_added(): void
    {
        $session = $this->classSessionAt(5);
        [$first, $second] = [$this->client(), $this->client()];
        $this->partialMock(BookingSessionService::class, function ($mock) use ($first, $second): void {
            $mock->shouldReceive('oneTimeAttend')->withArgs(fn (int $id) => $id === $first->id)->andReturnNull();
            $mock->shouldReceive('oneTimeAttend')->withArgs(fn (int $id) => $id === $second->id)->andThrow(new DeadlockException('Deadlock found'));
        });

        $this->postJson(self::URL . "/{$session->id}/walk-ins", ['user_ids' => [$first->id, $second->id]])
            ->assertInternalServerError()->assertJsonMissingPath('data.added')->assertDontSee('Deadlock');
    }

    #[Test]
    public function a_new_client_is_registered_only_together_with_the_seat(): void
    {
        $session = $this->fullSession(1);
        $new = ['fullname' => 'New Person', 'phone_number' => '0999777666'];

        $this->postJson(self::URL . "/{$session->id}/walk-ins/new", $new)->assertUnprocessable()->assertJsonStructure(['errors' => ['user_ids']]);
        $this->assertDatabaseMissing('users', ['phone_number' => '0999777666']);

        $session->update(['total_spots' => 2]);
        $id = $this->postJson(self::URL . "/{$session->id}/walk-ins/new", $new)->assertCreated()->json('data.id');
        $client = User::query()->findOrFail($id);
        $this->assertSame(UserRoleEnum::CUSTOMER, $client->role);
        $this->assertSame($session->id, BookingSession::query()->whereRelation('booking', 'user_id', $id)->sole()->class_session_id);
        // Pressed again after a lost connection.
        $this->postJson(self::URL . "/{$session->id}/walk-ins/new", $new)->assertUnprocessable()->assertJsonValidationErrors('phone_number');
    }

    #[Test]
    public function a_phone_number_or_email_in_use_is_said_while_typing(): void
    {
        $taken = $this->client();
        $gone = $this->client();
        $gone->delete();
        $isFree = fn (string $field, string $value): bool => $this->getJson('/admin/operations/clients/contact?' . http_build_query(compact('field', 'value')))->assertOk()->json('data.available');

        $this->assertFalse($isFree('phone_number', $taken->phone_number));
        $this->assertFalse($isFree('email', $taken->email));
        $this->assertTrue($isFree('phone_number', $gone->phone_number));
        $this->getJson('/admin/operations/clients/contact?field=password&value=x')->assertUnprocessable();
    }

    #[Test]
    public function refusals_are_in_the_language_of_the_panel(): void
    {
        $session = $this->classSessionAt(4);
        $seat = $this->reserve($session);

        $message = $this->withSession(['locale' => 'ar'])->postJson(self::URL . "/{$session->id}/attendance/{$seat->id}", ['status' => 'attended'])->assertUnprocessable()->json('message');

        $this->assertSame(__('dashboard.operations_ui.schedule.errors.check_in_not_open', locale: 'ar'), $message);
    }

    #[Test]
    #[TestWith(['', '#schedule'])]
    #[TestWith(['?date=2026-12-25&page=2&instructor_id=3&category_id=4', '#schedule/date=2026-12-25&page=2&instructor_id=3&category_id=4'])]
    #[TestWith(['?date=2026-12-25&session=7', '#schedule/date=2026-12-25/7'])]
    #[TestWith(['?date=2026-12-25&session=7&tab=waitlist', '#schedule/date=2026-12-25/7/tab=waitlist'])]
    #[TestWith(['?session=7&tab=walkin', '#schedule/7/walkin'])]
    #[TestWith(['?session=7&tab=attendees', '#schedule/7'])]
    #[TestWith(['/sessions/7', '#schedule/7'])]
    #[TestWith(['/sessions', '#schedule'])]
    #[TestWith(['?date=2026-02-31&session=0&page[]=1&tab=waitlist', '#schedule'])]
    #[TestWith(['?date=//evil.example&session=7/../x', '#schedule'])]
    public function an_address_of_the_old_panel_leads_to_the_same_place(string $old, string $new): void
    {
        $this->get('/admin/scheduler' . $old)->assertRedirect('/admin/operations' . $new);
    }

    #[Test]
    public function an_old_address_is_for_admins_too(): void
    {
        $this->actingAs($this->client())->get('/admin/scheduler?session=7')->assertForbidden();
        auth()->logout();
        $this->get('/admin/scheduler?session=7')->assertRedirect('/admin/login');
    }

    #[Test]
    public function only_admins_may_use_it(): void
    {
        $session = $this->classSessionAt(4);
        $this->actingAs($this->client());

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL . "/{$session->id}/capacity", ['capacity' => 5, 'reason' => 'x'])->assertForbidden();
        $this->postJson(self::URL . "/{$session->id}/walk-ins", ['user_ids' => [1]])->assertForbidden();
    }
}
