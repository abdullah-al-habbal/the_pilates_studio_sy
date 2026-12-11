<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\AppNotification;
use App\Models\Language;
use App\Models\User;
use App\Models\UserSetting;
use App\Notifications\WaitlistNotification;
use App\Services\BookingSession\BookingSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WaitlistNotificationsTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
    }

    private function language(string $code): Language
    {
        return Language::query()->firstWhere('code', $code)
            ?? Language::factory()->create(['code' => $code, 'name' => $code, 'direction' => $code === 'ar' ? 'rtl' : 'ltr']);
    }

    private function speaks(User $user, string $code): User
    {
        $language = $this->language($code);
        UserSetting::query()->updateOrCreate(['user_id' => $user->id], ['preferred_language_id' => $language->id, 'fcm_token' => null]);

        return $user->refresh();
    }

    private function offerTo(User $waiter): void
    {
        $session = $this->classSessionAt(1);
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $this->waiting($session, $waiter);
        app(BookingSessionService::class)->cancel($reservation->id, $holder);
    }

    #[Test]
    public function an_offer_lands_in_the_in_app_list_in_both_languages(): void
    {
        $waiter = $this->client();
        $this->offerTo($waiter);

        $row = AppNotification::query()->where('user_id', $waiter->id)->sole();
        $this->assertSame('waitlist_offer', $row->type);
        $this->assertSame(__('waitlist.notifications.waitlist_offer.title', [], 'en'), $row->getTranslation('title', 'en'));
        $this->assertSame(__('waitlist.notifications.waitlist_offer.title', [], 'ar'), $row->getTranslation('title', 'ar'));
        $this->assertArrayHasKey('offer_id', $row->data);
        $this->assertArrayHasKey('expires_at', $row->data);
    }

    #[Test]
    public function the_push_uses_the_clients_language_and_carries_deep_link_data(): void
    {
        $waiter = $this->speaks($this->client(), 'ar');
        $notification = new WaitlistNotification('waitlist_offer', ['entry_id' => 5, 'class_session_id' => 7, 'offer_id' => 9, 'expires_at' => null]);

        $push = $notification->toFcm($waiter);

        $this->assertSame(__('waitlist.notifications.waitlist_offer.title', [], 'ar'), $push['title']);
        $this->assertSame(['type' => 'waitlist_offer', 'entry_id' => '5', 'class_session_id' => '7', 'offer_id' => '9', 'expires_at' => ''], $push['data']);
    }

    #[Test]
    public function every_waitlist_type_has_texts_in_both_languages(): void
    {
        foreach (['waitlist_offer', 'waitlist_offer_expired', 'waitlist_booked', 'waitlist_offer_withdrawn', 'waitlist_removed', 'waitlist_closed'] as $type) {
            foreach (['en', 'ar'] as $locale) {
                foreach (['title', 'message'] as $field) {
                    $key = "waitlist.notifications.{$type}.{$field}";
                    $this->assertNotSame($key, __($key, [], $locale), "{$key} missing in {$locale}");
                }
            }
        }
    }

    #[Test]
    public function the_notifications_api_lists_filters_and_reads_in_app_notifications(): void
    {
        $waiter = $this->client();
        $this->offerTo($waiter);
        AppNotification::query()->create([
            'user_id' => $waiter->id,
            'type' => 'session_reminder',
            'title' => ['en' => 'Reminder', 'ar' => 'تذكير'],
            'message' => ['en' => 'Soon', 'ar' => 'قريبًا'],
            'data' => [],
        ]);
        AppNotification::query()->create([
            'user_id' => $this->client()->id,
            'type' => 'waitlist_offer',
            'title' => ['en' => 'Not yours', 'ar' => 'ليس لك'],
            'message' => ['en' => 'x', 'ar' => 'x'],
            'data' => [],
        ]);
        Sanctum::actingAs($waiter);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data.data');

        $offer = $this->getJson('/api/v1/notifications?type=waitlist_offer&per_page=5')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.type', 'waitlist_offer')
            ->assertJsonPath('data.data.0.is_read', false)
            ->assertJsonPath('data.meta.per_page', 5)
            ->json('data.data.0');
        $this->assertArrayHasKey('offer_id', $offer['data']);
        $this->assertNotNull($offer['created_at']);

        $this->language('ar');
        $this->withHeader('x-locale', 'ar')
            ->getJson("/api/v1/notifications/{$offer['id']}")
            ->assertOk()
            ->assertJsonPath('data.title', __('waitlist.notifications.waitlist_offer.title', [], 'ar'));

        $this->patchJson("/api/v1/notifications/{$offer['id']}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $ids = AppNotification::query()->where('user_id', $waiter->id)->pluck('id')->all();
        $this->patchJson('/api/v1/notifications/bulk/read', ['ids' => $ids])->assertOk();
        $this->assertSame(0, AppNotification::query()->where('user_id', $waiter->id)->whereNull('read_at')->count());
    }

    #[Test]
    public function a_client_cannot_read_someone_elses_notification(): void
    {
        $other = AppNotification::query()->create([
            'user_id' => $this->client()->id,
            'type' => 'waitlist_offer',
            'title' => ['en' => 'x', 'ar' => 'x'],
            'message' => ['en' => 'x', 'ar' => 'x'],
            'data' => [],
        ]);
        Sanctum::actingAs($this->client());

        $this->getJson("/api/v1/notifications/{$other->id}")->assertNotFound();
    }
}
