<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\LandingNotConfiguredException;
use App\Models\AppSetting;
use App\Models\Language;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The landing page fails fast, naming the missing setting, instead of a generic 503.
 */
final class LandingConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['code' => 'en', 'is_default' => true, 'is_active' => true]);
    }

    #[Test]
    public function it_renders_when_site_name_and_hero_image_exist(): void
    {
        $this->configureLanding();

        $this->assertDatabaseHas('app_settings', ['key' => 'site_name']);
        $this->assertDatabaseHas('app_settings', ['key' => 'hero_image']);

        $this->get('/')->assertOk();
    }

    #[Test]
    public function it_fails_fast_with_503_when_nothing_is_configured(): void
    {
        $this->get('/')->assertStatus(503);
    }

    #[Test]
    public function it_names_both_missing_settings(): void
    {
        $this->withoutExceptionHandling();

        try {
            $this->get('/');
            $this->fail('Expected LandingNotConfiguredException.');
        } catch (LandingNotConfiguredException $e) {
            $this->assertSame(['site_name', 'hero_image'], $e->missingSettings);
            $this->assertSame(503, $e->getStatusCode());
            $this->assertStringContainsString('[site_name, hero_image]', $e->getMessage());
        }
    }

    #[Test]
    public function it_names_only_the_missing_hero_image(): void
    {
        AppSetting::factory()->create(['key' => 'site_name', 'value' => 'Test Studio', 'type' => 'string']);
        $this->withoutExceptionHandling();

        $this->expectException(LandingNotConfiguredException::class);
        $this->expectExceptionMessage('[hero_image]');

        $this->get('/');
    }

    #[Test]
    public function it_names_only_the_missing_site_name(): void
    {
        AppSetting::factory()->create(['key' => 'hero_image', 'value' => 'hero/test.webp', 'type' => 'image']);
        $this->withoutExceptionHandling();

        $this->expectException(LandingNotConfiguredException::class);
        $this->expectExceptionMessage('[site_name]');

        $this->get('/');
    }

    #[Test]
    public function it_renders_the_hero_image_when_the_file_exists(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('hero/test.webp', 'img');
        $this->configureLanding();
        Log::spy();

        $this->get('/')
            ->assertOk()
            ->assertSee(Storage::disk('public')->url('hero/test.webp'), false);

        Log::shouldNotHaveReceived('warning');
    }

    #[Test]
    public function it_renders_without_hero_image_and_logs_a_warning_when_the_file_is_missing(): void
    {
        Storage::fake('public');
        $this->configureLanding();
        Log::spy();

        $this->get('/')
            ->assertOk()
            ->assertDontSee('hero/test.webp', false);

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => str_contains($message, 'hero image')
                && ($context['path'] ?? null) === 'hero/test.webp')
            ->once();
    }

    private function configureLanding(): void
    {
        AppSetting::factory()->create(['key' => 'site_name', 'value' => 'Test Studio', 'type' => 'string']);
        AppSetting::factory()->create(['key' => 'hero_image', 'value' => 'hero/test.webp', 'type' => 'image']);
    }
}
