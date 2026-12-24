<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ClassCategory;
use App\Models\Currency;
use App\Models\Instructor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OperationsInsightsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/insights';

    protected function setUp(): void
    {
        parent::setUp();

        Currency::factory()->create(['code' => config('currency.base_currency'), 'is_active' => true]);
    }

    #[Test]
    public function the_overview_shows_every_group_in_both_languages(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        ClassCategory::factory()->create();
        Instructor::factory()->create();

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $page = $this->get(self::URL . '/overview')->assertOk();

            foreach (['users', 'bookings', 'classes', 'notifications', 'insights', 'language', 'top_performers'] as $group) {
                $page->assertSee(__("widgets.{$group}.heading"));
            }
            $page->assertDontSee('widgets.')->assertDontSee('operations_ui.');
        }
    }

    #[Test]
    public function reports_are_for_the_main_admin_only(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson(self::URL . '/report?period=daily')->assertForbidden();

        $this->actingAs(User::factory()->mainAdmin()->create());

        foreach (['daily', 'monthly', 'yearly', 'custom&from=2026-01-01&to=2026-02-01'] as $period) {
            $this->get(self::URL . "/report?period={$period}&convert=1")->assertOk()
                ->assertSee(__('dashboard.pages.reports.popular_classes.heading'))
                ->assertDontSee('dashboard.pages');
        }

        $this->get(self::URL . '/report?period=custom')->assertOk()->assertSee(__('dashboard.pages.reports.filters.custom_hint'));
        $this->getJson(self::URL . '/report?period=custom&from=2026-02-01&to=2026-01-01')->assertJsonValidationErrors('to');
    }
}
