<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\WeekdayEnum;
use App\Models\Classes;
use App\Models\ClassSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A new class generates its own sessions, so a factory session with a random hour and date could land
 * on one of them and fail on the unique slot, once every few full runs.
 */
final class ClassSessionFactoryTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_factory_session_moves_off_a_slot_the_class_already_holds(): void
    {
        $class = Classes::factory()->onWeekdays(WeekdayEnum::values())->create(['start_time' => '09:00:00', 'end_time' => '09:50:00']);
        $taken = $class->sessions()->firstOrFail();
        $date = $taken->date->toDateString();

        $added = ClassSession::factory()->create(['class_id' => $class->id, 'date' => $date, 'start_time' => '09:00:00']);

        $this->assertSame($date, $added->date->toDateString());
        $this->assertSame('09:01:00', $added->start_time);
    }
}
