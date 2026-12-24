<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RecurrenceUnitEnum;
use App\Enums\WeekdayEnum;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassImage;
use App\Models\Instructor;
use App\Models\RecurrencePattern;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Adding and editing a class from the operations panel. */
final class OperationsClassFormTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/classes';

    private Instructor $instructor;

    private ClassCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
        $this->instructor = Instructor::factory()->create();
        $this->category = ClassCategory::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     *
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'instructor_id' => $this->instructor->id,
            'class_category_id' => $this->category->id,
            'title' => ['en' => 'Reformer Flow'],
            'schedule_mode' => 'weekdays',
            'weekdays' => [WeekdayEnum::SUNDAY->value, WeekdayEnum::WEDNESDAY->value],
            'start_date' => '2030-08-01',
            'end_date' => '2030-10-01',
            'start_time' => '16:00',
            'end_time' => '17:00',
            'total_spots' => 8,
            'status' => 'active',
        ], $overrides);
    }

    #[Test]
    public function a_weekday_class_is_created_with_its_sessions_and_needs_no_description_or_photo(): void
    {
        $this->postJson(self::URL, $this->form(['start_time' => '3:00 PM', 'end_time' => '5:00 PM']))->assertCreated();

        $class = Classes::query()->sole();

        $this->assertSame(['sunday', 'wednesday'], $class->weekdays);
        $this->assertNull($class->recurrence_pattern_id);
        $this->assertSame('15:00:00', $class->start_time);
        $this->assertSame('17:00:00', $class->end_time);
        $this->assertSame('15:00:00', $class->sessions()->first()->start_time);
        $this->assertGreaterThan(0, $class->sessions()->count());
        $this->assertNull($class->getTranslations('about')['en'] ?? null);
        $this->assertSame(0, ClassImage::query()->count());
    }

    #[Test]
    public function incomplete_or_clashing_schedules_are_refused(): void
    {
        $this->postJson(self::URL, $this->form(['weekdays' => []]))->assertJsonValidationErrors('weekdays');
        $this->postJson(self::URL, $this->form(['start_time' => '17:00', 'end_time' => '16:00']))->assertStatus(422);
        $this->assertSame(0, Classes::query()->count());

        $this->postJson(self::URL, $this->form())->assertCreated();
        $this->postJson(self::URL, $this->form(['start_time' => '16:30', 'end_time' => '17:30']))->assertStatus(422);

        $this->assertSame(1, Classes::query()->count());
    }

    #[Test]
    public function switching_to_a_repeat_pattern_clears_the_weekdays_and_rebuilds_the_sessions(): void
    {
        $weekly = RecurrencePattern::factory()->create([
            'name' => 'weekly',
            'label' => ['en' => 'Weekly'],
            'interval_days' => 7,
            'frequency_unit' => RecurrenceUnitEnum::WEEK,
            'frequency_interval' => 1,
        ]);
        $this->postJson(self::URL, $this->form())->assertCreated();
        $class = Classes::query()->sole();
        $before = $class->sessions()->count();

        $this->putJson(self::URL . "/{$class->id}", $this->form(['schedule_mode' => 'interval', 'weekdays' => null, 'recurrence_pattern_id' => $weekly->id]))->assertOk();

        $class->refresh();
        $this->assertNull($class->weekdays);
        $this->assertSame($weekly->id, $class->recurrence_pattern_id);
        $this->assertLessThan($before, $class->sessions()->count());
    }

    #[Test]
    public function photos_are_added_after_saving_and_survive_an_edit(): void
    {
        Storage::fake('public');
        $this->postJson(self::URL, $this->form())->assertCreated();
        $class = Classes::query()->sole();

        $this->postJson(self::URL . "/{$class->id}/images", [])->assertJsonValidationErrors('image');
        $this->post(self::URL . "/{$class->id}/images", ['image' => UploadedFile::fake()->image('hero.jpg'), 'is_primary' => 1], ['Accept' => 'application/json'])->assertCreated();
        $image = $class->images()->sole();
        Storage::disk('public')->assertExists($image->url);

        $this->putJson(self::URL . "/{$class->id}", $this->form(['total_spots' => 9]))->assertOk();

        $this->assertSame($image->url, $class->images()->sole()->url);
    }
}
