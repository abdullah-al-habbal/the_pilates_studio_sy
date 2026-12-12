<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BookingSession;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Instructor;
use App\Models\Language;
use App\Models\User;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The edit wizard's review step must describe what saving really does to the class's own sessions.
 */
final class ClassEditPreviewTest extends TestCase
{
    use RefreshDatabase;

    private Instructor $instructor;

    protected function setUp(): void
    {
        parent::setUp();
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        $this->actingAs(User::factory()->admin()->create());
        $this->instructor = Instructor::factory()->create();
    }

    private function makeClass(array $overrides = []): Classes
    {
        $start = StudioTime::now()->addDays(2);

        return Classes::factory()->create($overrides + [
            'instructor_id' => $this->instructor->id,
            'class_category_id' => ClassCategory::factory()->create()->id,
            'recurrence_pattern_id' => null,
            'weekdays' => [strtolower($start->format('l'))],
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $start->addDays(21)->format('Y-m-d'),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'total_spots' => 5,
            'status' => 'active',
        ]);
    }

    /** A second class with one session overlapping $class's first session, created without the generation observer. */
    private function overlappingClass(Classes $class): Classes
    {
        $other = Classes::withoutEvents(fn () => $this->makeClass(['start_time' => '09:30:00', 'end_time' => '10:30:00']));
        $first = $class->sessions()->orderBy('date')->first();
        ClassSession::factory()->create([
            'class_id' => $other->id, 'date' => $first->date->format('Y-m-d'), 'start_time' => '09:30:00', 'end_time' => '10:30:00',
        ]);

        return $other;
    }

    private function payload(Classes $class, array $overrides = []): array
    {
        return $overrides + [
            'class_id' => $class->id,
            'title' => ['en' => 'x'],
            'instructor_id' => $class->instructor_id,
            'class_category_id' => $class->class_category_id,
            'status' => $class->status->value,
            'schedule_mode' => 'weekdays',
            'weekdays' => array_map(fn ($day) => $day instanceof \BackedEnum ? $day->value : $day, (array) $class->weekdays),
            'start_date' => $class->start_date->format('Y-m-d'),
            'end_date' => $class->end_date->format('Y-m-d'),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'total_spots' => $class->total_spots,
        ];
    }

    #[Test]
    public function an_unchanged_class_reports_no_regeneration_and_no_conflicts(): void
    {
        $class = $this->makeClass();
        $sessions = $class->sessions()->count();
        $this->assertGreaterThan(0, $sessions);

        $this->postJson('/admin/operations/classes/preview', $this->payload($class))
            ->assertOk()
            ->assertJsonPath('data.mode', 'unchanged')
            ->assertJsonPath('data.conflict_count', 0)
            ->assertJsonPath('data.existing_sessions', $sessions)
            ->assertJsonPath('data.blocked_by_bookings', false);
    }

    #[Test]
    public function saving_an_unchanged_class_keeps_its_sessions(): void
    {
        $class = $this->makeClass();
        $ids = $class->sessions()->pluck('id')->all();

        $this->putJson("/admin/operations/classes/{$class->id}", $this->payload($class, ['class_id' => null, 'total_spots' => 6]))->assertOk();

        $this->assertSame($ids, $class->sessions()->pluck('id')->all());
    }

    #[Test]
    public function a_changed_schedule_ignores_the_classes_own_sessions_but_flags_other_classes(): void
    {
        $class = $this->makeClass();

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['end_time' => '10:30']))
            ->assertOk()
            ->assertJsonPath('data.mode', 'regenerate')
            ->assertJsonPath('data.conflict_count', 0);

        $other = $this->overlappingClass($class);

        $response = $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['end_time' => '10:30']))->assertOk();
        $this->assertGreaterThan(0, $response->json('data.conflict_count'));
        $this->assertSame([$other->id], collect($response->json('data.conflicts'))->pluck('class_id')->unique()->values()->all());
    }

    #[Test]
    public function a_changed_schedule_on_a_booked_class_is_reported_as_blocked(): void
    {
        $class = $this->makeClass();
        BookingSession::factory()->create(['class_session_id' => $class->sessions()->first()->id]);

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['end_time' => '10:30']))
            ->assertOk()
            ->assertJsonPath('data.mode', 'blocked')
            ->assertJsonPath('data.blocked_by_bookings', true);
    }

    #[Test]
    public function an_inactive_class_does_not_report_conflicts(): void
    {
        $class = $this->makeClass();
        $this->overlappingClass($class);

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['end_time' => '10:30', 'status' => 'inactive']))
            ->assertOk()
            ->assertJsonPath('data.conflict_count', 0);
    }

    #[Test]
    public function activating_an_inactive_class_checks_its_existing_sessions(): void
    {
        $class = $this->makeClass(['status' => 'inactive']);
        $this->overlappingClass($class);

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['status' => 'active']))
            ->assertOk()
            ->assertJsonPath('data.mode', 'unchanged')
            ->assertJsonPath('data.conflict_count', 1);
    }

    #[Test]
    public function the_preview_counts_sessions_that_were_customised_by_hand(): void
    {
        $class = $this->makeClass();
        $sessions = $class->sessions()->orderBy('date')->get();
        $sessions[0]->update(['total_spots' => 9]);
        $sessions[1]->delete();

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['end_time' => '10:30']))
            ->assertOk()
            ->assertJsonPath('data.mode', 'regenerate')
            ->assertJsonPath('data.customised_sessions', 2);

        $this->postJson('/admin/operations/classes/preview', $this->payload($class))
            ->assertJsonPath('data.customised_sessions', 0);
    }

    #[Test]
    public function handing_the_class_to_a_busy_instructor_is_flagged_in_the_preview_and_refused_on_save(): void
    {
        $class = $this->makeClass(['instructor_id' => Instructor::factory()->create()->id]);
        $busy = Instructor::factory()->create();
        $other = Classes::withoutEvents(fn () => $this->makeClass(['instructor_id' => $busy->id]));
        $first = $class->sessions()->orderBy('date')->first();
        ClassSession::factory()->create(['class_id' => $other->id, 'date' => $first->date->format('Y-m-d'), 'start_time' => '09:00:00', 'end_time' => '10:00:00']);

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['instructor_id' => $busy->id]))
            ->assertOk()
            ->assertJsonPath('data.mode', 'unchanged')
            ->assertJsonPath('data.conflict_count', 1);

        $this->putJson("/admin/operations/classes/{$class->id}", $this->payload($class, ['class_id' => null, 'instructor_id' => $busy->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('instructor_id');

        $this->assertNotSame($busy->id, $class->fresh()->instructor_id);
    }

    #[Test]
    public function a_new_class_preview_still_works_without_class_id(): void
    {
        $class = $this->makeClass();

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['class_id' => null]))
            ->assertOk()
            ->assertJsonPath('data.mode', 'create');
    }

    #[Test]
    public function an_unknown_class_id_is_rejected(): void
    {
        $class = $this->makeClass();

        $this->postJson('/admin/operations/classes/preview', $this->payload($class, ['class_id' => 999999]))->assertStatus(422);
    }
}
