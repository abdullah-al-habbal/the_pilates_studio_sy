<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\UrgentVacancyNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The bell in the header of the operation panel. */
final class OperationsAlertsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/alerts';

    private function alert(User $admin, string $title = 'Urgent'): void
    {
        $admin->notify(new UrgentVacancyNotification($title, 'A seat is free', '/admin/scheduler?session=3', 'Open scheduler'));
    }

    #[Test]
    public function an_admin_reads_marks_and_removes_only_their_own_alerts(): void
    {
        [$admin, $other] = User::factory()->admin()->count(2)->create();
        $this->alert($admin, 'First');
        $this->travel(1)->minutes();
        $this->alert($admin, 'Second');
        $this->alert($other);
        $this->actingAs($admin);

        $data = $this->getJson(self::URL)->assertOk()->json('data');
        $this->assertSame(2, $data['unread']);
        $this->assertSame(['Second', 'First'], array_column($data['items'], 'title'));
        $this->assertSame(['/admin/scheduler?session=3', 'Open scheduler', false], [$data['items'][0]['url'], $data['items'][0]['url_label'], $data['items'][0]['read']]);

        $this->postJson(self::URL . '/read')->assertOk();
        $this->assertSame(0, $this->getJson(self::URL)->json('data.unread'));
        $this->assertSame(1, $other->unreadNotifications()->count());

        $this->deleteJson(self::URL . '/' . $other->notifications()->value('id'))->assertOk();
        $this->assertSame(1, $other->notifications()->count());

        $this->deleteJson(self::URL . "/{$data['items'][0]['id']}")->assertOk();
        $this->assertSame(['First'], $admin->notifications()->get()->pluck('data.title')->all());

        $this->deleteJson(self::URL)->assertOk();
        $this->assertSame([0, 1], [$admin->notifications()->count(), $other->notifications()->count()]);
    }

    #[Test]
    public function clients_and_visitors_are_turned_away(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson(self::URL)->assertForbidden();
    }

    #[Test]
    public function alerts_stored_before_keep_their_text_link_and_read_state(): void
    {
        $admin = User::factory()->admin()->create();
        $this->alert($admin, 'New shape');
        $row = ['notifiable_type' => $admin->getMorphClass(), 'notifiable_id' => $admin->id, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()];
        $old = ['actions' => [['name' => 'open_scheduler', 'label' => 'فتح', 'url' => '/admin/scheduler?date=2026-12-25&session=3', 'size' => 'sm']],
            'body' => 'Body', 'color' => null, 'duration' => 'persistent', 'status' => 'danger', 'title' => 'Old shape', 'view' => null, 'viewData' => []];
        DB::table('notifications')->insert([
            ['id' => (string) Str::uuid(), 'type' => 'Old\\Panel\\DatabaseNotification', 'data' => json_encode($old), 'read_at' => now(), ...$row],
            ['id' => (string) Str::uuid(), 'type' => 'Old\\Panel\\DatabaseNotification', 'data' => json_encode(['title' => 'No link', 'actions' => []]), 'read_at' => null, ...$row],
        ]);

        $migration = require database_path('migrations/2026_12_25_000100_convert_stored_admin_alerts.php');
        $migration->up();
        $migration->up();

        $items = collect($this->actingAs($admin)->getJson(self::URL)->assertOk()->json('data.items'))->keyBy('title');
        $this->assertSame('/admin/scheduler?session=3', $items['New shape']['url']);
        $this->assertSame(['Body', '/admin/scheduler?date=2026-12-25&session=3', 'فتح', true], [$items['Old shape']['body'], $items['Old shape']['url'], $items['Old shape']['url_label'], $items['Old shape']['read']]);
        $this->assertSame(['', null, false], [$items['No link']['body'], $items['No link']['url'], $items['No link']['read']]);
        $this->assertSame([UrgentVacancyNotification::class], DB::table('notifications')->distinct()->pluck('type')->all());
    }
}
