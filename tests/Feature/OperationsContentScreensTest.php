<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\CenterMerchandiseCategory;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\Currency;
use App\Models\ExchangeRateAudit;
use App\Models\Language;
use App\Models\NotificationTemplate;
use App\Models\Price;
use App\Models\RecurrencePattern;
use App\Models\StaticPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Rules of the smaller records screens. */
final class OperationsContentScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->mainAdmin()->create());
    }

    private function url(string $screen, string $path = ''): string
    {
        return "/admin/operations/records/{$screen}{$path}";
    }

    private function version(string $screen, int $id): string
    {
        return $this->getJson($this->url($screen, "/{$id}"))->assertOk()->json('data.version');
    }

    #[Test]
    public function class_categories_keep_a_unique_web_name_and_stay_while_classes_use_them(): void
    {
        $class = Classes::factory()->create();
        $used = $class->category;

        $this->postJson($this->url('class-categories'), ['name' => ['en' => 'New', 'ar' => 'جديد'], 'slug' => $used->slug])
            ->assertJsonValidationErrors('slug');
        $this->postJson($this->url('class-categories'), ['name' => ['en' => 'New', 'ar' => 'جديد'], 'slug' => 'brand-new', 'color' => '#000000'])
            ->assertCreated();
        $this->assertDatabaseHas('class_categories', ['slug' => 'brand-new']);

        $this->postJson($this->url('class-categories', "/{$used->id}/delete"))->assertStatus(422);
        $this->assertNotSoftDeleted($used);
        $this->assertCount(2, ClassCategory::query()->get());
    }

    #[Test]
    public function a_category_keeps_its_own_web_name_but_cannot_take_anothers(): void
    {
        ClassCategory::factory()->create(['slug' => 'mat']);
        $category = ClassCategory::factory()->create(['slug' => 'reformer']);
        $url = $this->url('class-categories', "/{$category->id}");
        $name = ['en' => 'Updated', 'ar' => 'محدث'];

        $this->postJson($url, ['name' => $name, 'slug' => 'mat', 'version' => $this->version('class-categories', $category->id)])->assertJsonValidationErrors('slug');
        $this->postJson($url, ['name' => $name, 'slug' => 'reformer', 'version' => $this->version('class-categories', $category->id)])->assertOk();

        $this->assertSame('Updated', $category->refresh()->getTranslation('name', 'en'));
        $this->assertSame('reformer', $category->slug);
    }

    #[Test]
    public function website_pages_are_edited_but_never_added_and_scripts_are_removed(): void
    {
        $page = StaticPage::query()->create(['slug' => 'about', 'title' => ['en' => 'About', 'ar' => 'من نحن'], 'content' => ['en' => '<p>Old</p>', 'ar' => '<p>قديم</p>']]);

        $this->postJson($this->url('static-pages'), [])->assertStatus(422);
        $this->postJson($this->url('static-pages', "/{$page->id}"), [
            'version' => $this->version('static-pages', $page->id),
            'slug' => 'changed',
            'is_active' => 1,
            'sort_order' => 2,
            'title' => ['en' => 'About us', 'ar' => 'من نحن'],
            'content' => ['en' => '<h2>Hi</h2><script>alert(1)</script><a href="javascript:x()" onclick="y()">go</a>', 'ar' => '<p>نص</p>'],
        ])->assertOk();

        $html = $page->refresh()->getTranslation('content', 'en');
        $this->assertStringContainsString('<h2>Hi</h2>', $html);
        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertSame('about', $page->slug);
        $this->postJson($this->url('static-pages', "/{$page->id}/delete"))->assertStatus(422);
    }

    #[Test]
    public function a_store_category_with_items_is_not_deleted(): void
    {
        $empty = CenterMerchandiseCategory::query()->create(['name' => ['en' => 'Empty', 'ar' => 'فارغة']]);

        $this->postJson($this->url('merchandise-categories', "/{$empty->id}/delete"))->assertOk();
        $this->assertNull(CenterMerchandiseCategory::query()->find($empty->id));
    }

    #[Test]
    public function notification_texts_keep_their_extra_data(): void
    {
        $this->postJson($this->url('notification-templates'), [
            'key' => 'hello', 'title' => ['en' => 'Hi', 'ar' => 'أهلاً'], 'body' => ['en' => 'At :time', 'ar' => 'في :time'],
            'is_active' => 0, 'data' => [['name' => 'screen', 'value' => 'home']],
        ])->assertCreated();

        $template = NotificationTemplate::query()->where('key', 'hello')->sole();
        $this->assertSame(['screen' => 'home'], $template->data);
        $this->assertSame('أهلاً', $template->getTranslation('title', 'ar'));
        $this->assertFalse($template->is_active);
        $this->assertCount(1, $this->getJson($this->url('notification-templates', '?filters[active]=no&search=hello'))->json('data'));
    }

    #[Test]
    public function a_sent_notification_can_be_corrected_and_deleted(): void
    {
        $sent = AppNotification::query()->create(['user_id' => User::factory()->create()->id, 'type' => 'text', 'title' => ['en' => 'A', 'ar' => 'أ'], 'message' => ['en' => 'B', 'ar' => 'ب'], 'data' => []]);

        $this->postJson($this->url('sent-notifications', "/{$sent->id}"), [
            'version' => $this->version('sent-notifications', $sent->id), 'user_id' => $sent->user_id, 'type' => 'alert',
            'title' => ['en' => 'Fixed', 'ar' => 'صحيح'], 'message' => ['en' => 'B', 'ar' => 'ب'],
        ])->assertOk();
        $this->assertSame('alert', $sent->refresh()->type);

        $this->postJson($this->url('sent-notifications', "/{$sent->id}/delete"))->assertOk();
        $this->assertDatabaseCount('app_notifications', 0);
    }

    #[Test]
    public function there_is_always_exactly_one_default_language(): void
    {
        Language::query()->delete();
        $english = Language::factory()->create(['code' => 'en', 'is_default' => true, 'is_active' => true]);

        $this->postJson($this->url('languages'), ['code' => 'fr', 'name' => 'French', 'direction' => 'ltr', 'is_active' => 1, 'is_default' => 1])->assertCreated();

        $this->assertFalse($english->refresh()->is_default);
        $french = Language::query()->where('code', 'fr')->sole();
        $this->postJson($this->url('languages', "/{$french->id}/delete"))->assertStatus(422);
        $this->postJson($this->url('languages', "/{$french->id}"), ['code' => 'fr', 'name' => 'French', 'direction' => 'ltr', 'is_active' => 1, 'is_default' => 0, 'version' => $this->version('languages', $french->id)])
            ->assertStatus(422);
    }

    #[Test]
    public function a_repeat_pattern_in_use_is_not_deleted(): void
    {
        $this->postJson($this->url('recurrence-patterns'), ['name' => 'every-3', 'label' => ['en' => 'Every 3 days', 'ar' => 'كل 3 أيام'], 'interval_days' => 3])->assertCreated();
        $pattern = RecurrencePattern::query()->where('name', 'every-3')->sole();
        Classes::factory()->create(['recurrence_pattern_id' => $pattern->id, 'weekdays' => null]);

        $this->postJson($this->url('recurrence-patterns', "/{$pattern->id}/delete"))->assertStatus(422);
        $this->assertModelExists($pattern);
    }

    #[Test]
    public function a_new_rate_is_audited_and_a_currency_in_use_is_not_deleted(): void
    {
        Currency::factory()->create(['code' => 'USD', 'exchange_rate' => 1, 'is_active' => true]);
        $this->postJson($this->url('currencies'), ['code' => 'syp', 'name' => ['en' => 'Pound', 'ar' => 'ليرة'], 'symbol' => 'SP', 'decimal_places' => 0, 'exchange_rate' => 100, 'is_active' => 1])->assertCreated();
        $currency = Currency::query()->where('code', 'SYP')->sole();
        $audits = ExchangeRateAudit::query()->count();

        $this->postJson($this->url('currencies', "/{$currency->id}"), ['code' => 'SYP', 'name' => ['en' => 'Pound', 'ar' => 'ليرة'], 'symbol' => 'SP', 'decimal_places' => 0, 'exchange_rate' => 125, 'is_active' => 1, 'version' => $this->version('currencies', $currency->id)])->assertOk();
        $this->assertSame(125.0, $currency->refresh()->exchange_rate);
        $this->assertSame($audits + 1, ExchangeRateAudit::query()->count());

        Price::factory()->create(['currency_id' => $currency->id, 'priceable_type' => Classes::class, 'priceable_id' => 1]);
        $this->postJson($this->url('currencies', "/{$currency->id}/delete"))->assertStatus(422);
        $this->assertModelExists($currency);
    }
}
