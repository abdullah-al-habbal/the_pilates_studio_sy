<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassSessionStatusEnum;
use App\Enums\WeekdayEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Sessions and photos of one class, as managed from its page in the operations panel. */
final class OperationsClassSessionsTest extends TestCase
{
    use RefreshDatabase;

    private Classes $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
        $this->class = Classes::withoutEvents(fn () => Classes::factory()->onWeekdays([WeekdayEnum::SUNDAY])->create());
    }

    private function url(string $path = ''): string
    {
        return "/admin/operations/classes/{$this->class->id}/{$path}";
    }

    /** @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['date' => '2030-05-06', 'start_time' => '09:00', 'end_time' => '10:00', 'total_spots' => 8, 'status' => 'scheduled'];
    }

    private function book(ClassSession $session): void
    {
        BookingSession::factory()->create([
            'booking_id' => Booking::factory()->create(['user_id' => User::factory()])->id,
            'class_session_id' => $session->id,
        ]);
    }

    #[Test]
    public function a_session_is_added_changed_and_deleted_with_any_status(): void
    {
        $id = $this->postJson($this->url('sessions'), $this->form())->assertCreated()->json('data.id');

        foreach (ClassSessionStatusEnum::cases() as $status) {
            $this->putJson($this->url("sessions/{$id}"), $this->form(['status' => $status->value]))->assertOk();
            $this->assertSame($status, ClassSession::findOrFail($id)->status);
        }

        $this->deleteJson($this->url("sessions/{$id}"))->assertNoContent();
        $this->assertSoftDeleted('class_sessions', ['id' => $id]);
    }

    #[Test]
    public function the_slot_of_a_deleted_session_can_be_used_again(): void
    {
        $id = $this->postJson($this->url('sessions'), $this->form())->json('data.id');
        $this->deleteJson($this->url("sessions/{$id}"))->assertNoContent();

        $this->assertSame($id, $this->postJson($this->url('sessions'), $this->form(['total_spots' => 5]))->assertCreated()->json('data.id'));
        $this->assertSame(5, ClassSession::findOrFail($id)->total_spots);
    }

    #[Test]
    public function moving_a_session_onto_a_deleted_slot_is_refused_with_a_message(): void
    {
        $gone = $this->postJson($this->url('sessions'), $this->form())->json('data.id');
        $this->deleteJson($this->url("sessions/{$gone}"));
        $other = $this->postJson($this->url('sessions'), $this->form(['date' => '2030-05-07']))->json('data.id');

        $this->putJson($this->url("sessions/{$other}"), $this->form())->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    #[Test]
    public function overlaps_and_backwards_times_are_refused(): void
    {
        $this->postJson($this->url('sessions'), $this->form())->assertCreated();

        $this->postJson($this->url('sessions'), $this->form(['start_time' => '09:30', 'end_time' => '10:30']))->assertJsonValidationErrors('date');
        $this->postJson($this->url('sessions'), $this->form(['start_time' => '12:00', 'end_time' => '11:00']))->assertJsonValidationErrors('end_time');
    }

    #[Test]
    public function a_booked_session_cannot_be_changed_or_deleted(): void
    {
        $session = ClassSession::factory()->create(['class_id' => $this->class->id, 'date' => '2030-05-06']);
        $this->book($session);

        $this->putJson($this->url("sessions/{$session->id}"), $this->form())->assertJsonValidationErrors(['session' => __('dashboard.operations_ui.classes.booked_session_change')]);
        $this->deleteJson($this->url("sessions/{$session->id}"))->assertJsonValidationErrors(['session' => __('dashboard.operations_ui.classes.booked_session_delete')]);
        $this->assertNotSoftDeleted($session);
    }

    #[Test]
    public function a_session_of_another_class_is_not_reachable_through_this_one(): void
    {
        $foreign = ClassSession::factory()->create(['class_id' => Classes::withoutEvents(fn () => Classes::factory()->create())->id]);

        $this->putJson($this->url("sessions/{$foreign->id}"), $this->form())->assertNotFound();
        $this->deleteJson($this->url("sessions/{$foreign->id}"))->assertNotFound();
    }

    #[Test]
    public function the_class_page_offers_session_and_photo_controls_in_both_languages(): void
    {
        Storage::fake('public');
        $this->postJson($this->url('images'), ['image' => UploadedFile::fake()->image('a.jpg'), 'is_primary' => true])->assertCreated();
        $free = ClassSession::factory()->create(['class_id' => $this->class->id, 'date' => '2030-05-06']);
        $booked = ClassSession::factory()->create(['class_id' => $this->class->id, 'date' => '2030-05-07']);
        $this->book($booked);

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);

            $this->get($this->url('view'))->assertOk()
                ->assertSee('data-do="session-add"', false)
                ->assertSee('data-do="session-delete" data-id="' . $free->id . '"', false)
                ->assertDontSee('data-do="session-delete" data-id="' . $booked->id . '"', false)
                ->assertSee('data-image-upload', false)
                ->assertSee(ClassSessionStatusEnum::COMPLETED->getLabel())
                ->assertDontSee('dashboard.operations_ui');
        }
    }

    #[Test]
    public function every_text_of_the_class_page_exists_in_arabic(): void
    {
        $english = array_keys(trans('dashboard.operations_ui.classes', locale: 'en'));
        $arabic = array_keys(trans('dashboard.operations_ui.classes', locale: 'ar'));

        $this->assertSame([], array_values(array_diff($english, $arabic)));
    }
}
