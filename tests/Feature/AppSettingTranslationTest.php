<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Admin\Resources\AppSettings\Pages\EditAppSetting;
use App\Filament\Admin\Resources\AppSettings\Pages\ListAppSettings;
use App\Filament\Admin\Resources\AppSettings\Pages\ViewAppSetting;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\AppSetting;
use App\Models\Language;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * app_settings.description is translatable: the API answers in the `x-locale` language with an
 * English fallback, and admins edit both languages in Filament.
 */
final class AppSettingTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_11_000300_make_app_setting_descriptions_translatable.php';

    protected function setUp(): void
    {
        parent::setUp();
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        // Mobile gatekeeping (app version headers, a sellable package) is covered elsewhere.
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
    }

    private function setting(array $attributes = []): AppSetting
    {
        return AppSetting::factory()->create($attributes + [
            'key' => 'test_setting',
            'value' => 'hello',
            'type' => 'string',
            'description' => ['en' => 'English text', 'ar' => 'نص عربي'],
        ]);
    }

    #[Test]
    public function the_description_follows_the_x_locale_header(): void
    {
        $this->setting();

        $this->withHeader('x-locale', 'ar')
            ->getJson('/api/v1/public/app-settings/test_setting')
            ->assertOk()
            ->assertJsonPath('data.description', 'نص عربي');

        $this->withHeader('x-locale', 'en')
            ->getJson('/api/v1/public/app-settings/test_setting')
            ->assertOk()
            ->assertJsonPath('data.description', 'English text');
    }

    #[Test]
    public function an_unknown_language_or_a_missing_translation_falls_back_to_english(): void
    {
        $this->setting();
        $this->setting(['key' => 'english_only', 'description' => ['en' => 'Only English']]);

        $this->withHeader('x-locale', 'fr')
            ->getJson('/api/v1/public/app-settings/test_setting')
            ->assertOk()
            ->assertJsonPath('data.description', 'English text');

        $this->withHeader('x-locale', 'ar')
            ->getJson('/api/v1/public/app-settings/english_only')
            ->assertOk()
            ->assertJsonPath('data.description', 'Only English');
    }

    #[Test]
    public function without_the_header_the_api_keeps_the_app_locale(): void
    {
        $this->setting();
        app()->setLocale('en');

        $this->getJson('/api/v1/public/app-settings/test_setting')
            ->assertOk()
            ->assertJsonPath('data.description', 'English text');
    }

    #[Test]
    public function show_by_key_returns_the_real_row(): void
    {
        $this->setting();

        $this->getJson('/api/v1/public/app-settings/test_setting')
            ->assertOk()
            ->assertJsonPath('data.key', 'test_setting')
            ->assertJsonPath('data.value', 'hello');
    }

    #[Test]
    public function an_unknown_key_is_a_404(): void
    {
        $this->getJson('/api/v1/public/app-settings/no_such_key')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'APP_SETTING_NOT_FOUND');
    }

    #[Test]
    public function an_image_setting_returns_its_public_url(): void
    {
        $this->setting(['key' => 'test_image', 'type' => 'image', 'value' => 'app-settings/logo.webp']);

        $this->getJson('/api/v1/public/app-settings/test_image')
            ->assertOk()
            ->assertJsonPath('data.value', Storage::disk('public')->url('app-settings/logo.webp'));

        $listed = collect($this->getJson('/api/v1/public/app-settings')->assertOk()->json('data'))
            ->firstWhere('key', 'test_image');
        $this->assertSame(Storage::disk('public')->url('app-settings/logo.webp'), $listed['value']);
    }

    #[Test]
    public function the_migration_keeps_admin_text_as_english_and_adds_missing_arabic(): void
    {
        $migration = require base_path(self::MIGRATION);

        // ALTER TABLE commits the test transaction, so this test cleans up after itself.
        try {
            $migration->down();
            DB::table('app_settings')->insert([
                ['key' => 'site_name', 'value' => 'x', 'type' => 'string', 'description' => 'Edited by an admin'],
                ['key' => 'walk_in_price', 'value' => '16', 'type' => 'number', 'description' => null],
                ['key' => 'custom_key', 'value' => 'x', 'type' => 'string', 'description' => 'Not in the map'],
            ]);
            DB::table('app_settings')->where('key', 'waitlist_join_requires_credits')
                ->update(['description' => 'Joining a waitlist requires an active package with credits (QA Q3)']);

            $migration->up();

            $read = fn (string $key): ?array => json_decode((string) DB::table('app_settings')->where('key', $key)->value('description'), true);

            $this->assertSame(['en' => 'Edited by an admin', 'ar' => 'اسم الاستوديو'], $read('site_name'));
            $this->assertSame('Price of one class without a package, in the base currency', $read('walk_in_price')['en']);
            $this->assertNotEmpty($read('walk_in_price')['ar']);
            $this->assertSame(['en' => 'Not in the map'], $read('custom_key'));
            $this->assertSame('Joining a waitlist needs an active package with credits', $read('waitlist_join_requires_credits')['en']);

            // Running it again changes nothing.
            $before = DB::table('app_settings')->orderBy('id')->pluck('description')->all();
            $migration->down();
            $migration->up();
            $this->assertSame(['en' => 'Edited by an admin', 'ar' => 'اسم الاستوديو'], $read('site_name'));
            $this->assertCount(count($before), DB::table('app_settings')->pluck('id'));
        } finally {
            DB::table('app_settings')->whereIn('key', ['site_name', 'walk_in_price', 'custom_key'])->delete();
            DB::table('languages')->delete();
        }
    }

    #[Test]
    public function admins_edit_the_description_per_language_in_filament(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->admin()->create());
        $setting = $this->setting();

        Livewire::test(ListAppSettings::class)->assertOk();
        Livewire::test(ViewAppSetting::class, ['record' => $setting->getRouteKey()])->assertOk();

        Livewire::test(EditAppSetting::class, ['record' => $setting->getRouteKey()])
            ->set('activeLocale', 'ar')
            ->fillForm(['description' => 'وصف جديد'])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting->refresh();
        $this->assertSame('وصف جديد', $setting->getTranslation('description', 'ar'));
        $this->assertSame('English text', $setting->getTranslation('description', 'en'));
    }
}
