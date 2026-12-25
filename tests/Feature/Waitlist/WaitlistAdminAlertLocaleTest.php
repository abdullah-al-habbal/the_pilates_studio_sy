<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Models\User;
use App\Notifications\UrgentVacancyNotification;
use App\Services\BookingSession\BookingSessionService;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification as NotificationRow;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Database notifications store rendered text, so the urgent alert must use the app's default
 * locale, not the locale of the request that freed the seat (a client on `x-locale: ar`).
 */
final class WaitlistAdminAlertLocaleTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    #[Test]
    public function the_urgent_alert_is_written_in_the_default_locale_whatever_the_request_locale(): void
    {
        $admin = User::factory()->admin()->create();
        // Starts in 2h, three eligible waiting: 3 × 30 + 60 = 150 min needed > 120 left → urgent.
        $session = $this->classSessionAt(1, StudioTime::now()->addHours(2), [
            'title' => ['en' => 'Reformer Flow', 'ar' => 'ريفورمر فلو'],
        ]);
        $reservation = $this->reserve($session);
        $this->waiting($session);
        $this->waiting($session);
        $this->waiting($session);

        // No default language row in the test DB, so the default is app.fallback_locale (en).
        app()->setLocale('ar');

        app(BookingSessionService::class)->cancel($reservation->id, $admin, adminOverride: true);

        $alert = NotificationRow::query()->where('type', UrgentVacancyNotification::class)->sole();
        $this->assertSame(__('waitlist.admin.urgent_title', [], 'en'), $alert->data['title']);
        $this->assertStringContainsString('Reformer Flow', $alert->data['body']);
        $this->assertStringNotContainsString('ريفورمر', $alert->data['body']);
        $this->assertSame(__('waitlist.admin.open_schedule', [], 'en'), $alert->data['url_label']);
        $this->assertMatchesRegularExpression('~^/admin/operations#schedule/date=\d{4}-\d{2}-\d{2}/\d+/tab=waitlist$~', $alert->data['url']);

        // The caller's locale is restored afterwards.
        $this->assertSame('ar', app()->getLocale());
    }
}
