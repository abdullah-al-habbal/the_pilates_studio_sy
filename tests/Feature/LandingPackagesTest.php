<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Language;
use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LandingPackagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['code' => 'en', 'is_default' => true, 'is_active' => true]);

        // The landing page fails fast (503) unless the site name and hero image exist, so enforce both here.
        AppSetting::factory()->create(['key' => 'site_name', 'value' => 'Test Studio', 'type' => 'string']);
        AppSetting::factory()->create(['key' => 'hero_image', 'value' => 'hero/test.webp', 'type' => 'image']);

        $this->assertDatabaseHas('app_settings', ['key' => 'site_name']);
        $this->assertDatabaseHas('app_settings', ['key' => 'hero_image']);
    }

    #[Test]
    public function landing_page_shows_no_expiry_for_unlimited_packages(): void
    {
        Package::factory()->create(['name' => ['en' => 'Unlimited Pack'], 'validity_days' => null]);
        Package::factory()->create(['name' => ['en' => 'Zero Pack'], 'validity_days' => 0]);
        Package::factory()->create(['name' => ['en' => 'Monthly Pack'], 'validity_days' => 30]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Unlimited Pack');
        $response->assertSee('Zero Pack');
        $response->assertSee('Monthly Pack');
        $response->assertSee(__('landing.no_expiry'));
        $response->assertSee('30 ' . __('landing.days_unit'));
        $this->assertDoesNotMatchRegularExpression(
            '/(?<!\d)0 ' . preg_quote(__('landing.days_unit'), '/') . '/',
            $response->getContent(),
        );
    }
}
