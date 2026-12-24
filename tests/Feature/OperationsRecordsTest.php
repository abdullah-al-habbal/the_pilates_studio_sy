<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Records\ScreenRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What every records screen must do, whatever it holds. */
final class OperationsRecordsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/records';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    #[Test]
    public function every_screen_lists_in_both_languages_and_keeps_customers_out(): void
    {
        $screens = app(ScreenRegistry::class)->all();
        $this->assertNotEmpty($screens);
        $customer = User::factory()->create();
        $admin = User::factory()->mainAdmin()->create();

        foreach ($screens as $key => $screen) {
            $this->actingAs($customer)->getJson(self::URL . "/{$key}")->assertForbidden();

            foreach (['en', 'ar'] as $locale) {
                app()->setLocale($locale);
                $response = $this->actingAs($admin)->withSession(['locale' => $locale])->getJson(self::URL . "/{$key}?search=a");
                $response->assertOk();
                $this->assertStringNotContainsString('dashboard.operations_ui', (string) $response->getContent(), "{$key} has a missing text");

                foreach (array_keys($screen->sorts()) as $sort) {
                    $this->getJson(self::URL . "/{$key}?sort={$sort}")->assertOk();
                }

                foreach ($screen->filters() as $filter => $definition) {
                    foreach (array_keys($definition['options']) as $value) {
                        $this->getJson(self::URL . "/{$key}?filters[{$filter}]=" . urlencode((string) $value))->assertOk();
                    }
                }

                if ($screen->canCreate()) {
                    $form = $this->getJson(self::URL . "/{$key}/new")->assertOk();
                    $this->assertStringNotContainsString('dashboard.operations_ui', (string) $form->getContent(), "{$key} form has a missing text");
                }
            }
        }
    }

    #[Test]
    public function an_unknown_screen_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson(self::URL . '/nothing')->assertNotFound();
    }
}
