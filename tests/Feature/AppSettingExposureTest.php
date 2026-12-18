<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Enums\UserStatusEnum;
use App\Filament\Admin\Resources\AppSettings\AppSettingResource;
use App\Filament\Admin\Resources\AppSettings\Pages\CreateAppSetting;
use App\Filament\Admin\Resources\AppSettings\Pages\EditAppSetting;
use App\Filament\Admin\Resources\AppSettings\Pages\ListAppSettings;
use App\Filament\Admin\Resources\AppSettings\Pages\ViewAppSetting;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\AppSetting;
use App\Models\Language;
use App\Models\User;
use App\Services\AppSetting\AppSettingService;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingFields;
use App\ValueObjects\Landing\LandingSettingsVO;
use Database\Seeders\AppSettingSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Tests\TestCase;

/** Who may read or change settings, what the website prints from them, and what the mobile API returns. */
final class AppSettingExposureTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/settings';

    private const PAYLOAD = '</script><script>alert("x")</script>';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        $this->seed(AppSettingSeeder::class);
    }

    private function setting(string $key): AppSetting
    {
        return AppSetting::query()->where('key', $key)->firstOrFail();
    }

    private function store(string $key, string $value): void
    {
        $this->setting($key)->update(['value' => $value]);
    }

    private function website(): string
    {
        return (string) $this->get('/')->assertOk()->getContent();
    }

    /** @return array<string, mixed> */
    private function structuredData(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    // ── Website output ──────────────────────────────────────────────────

    #[Test]
    public function a_script_in_a_setting_stays_text_and_the_structured_data_stays_valid(): void
    {
        foreach (['site_name', 'site_tagline', 'site_description', 'contact_address', 'hero_title', 'footer_copyright'] as $key) {
            $this->store($key, json_encode(['en' => "{$key} " . self::PAYLOAD, 'ar' => 'ب'], JSON_UNESCAPED_SLASHES));
        }
        $this->store('contact_phone', self::PAYLOAD);

        $html = $this->website();
        $data = $this->structuredData($html);

        $this->assertStringNotContainsString('<script>alert(', $html);
        $this->assertSame('site_name ' . self::PAYLOAD, $data['name']);
        $this->assertSame('site_description ' . self::PAYLOAD, $data['description']);
        $this->assertSame('contact_address ' . self::PAYLOAD, $data['address']['streetAddress']);
        $this->assertSame(self::PAYLOAD, $data['telephone']);
    }

    #[Test]
    public function only_real_web_links_reach_the_footer_and_the_structured_data(): void
    {
        $this->store('social_instagram', '{"url":"https://instagram.com/studio","icon":"instagram"}');
        $this->store('social_facebook', '{"url":"","icon":"facebook"}');
        $this->store('social_twitter', '{"url":"javascript:alert(1)","icon":"twitter"}');
        $this->store('social_youtube', 'not json');

        $html = $this->website();

        $this->assertSame(['https://instagram.com/studio'], $this->structuredData($html)['sameAs']);
        $this->assertStringContainsString('href="https://instagram.com/studio"', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
        $this->assertStringNotContainsString('data-lucide="facebook"', $html);
        $this->assertStringNotContainsString('data-lucide="twitter"', $html);
    }

    #[Test]
    public function stored_colors_cannot_add_css_and_an_unreadable_one_uses_the_default(): void
    {
        $this->store('brand_primary_color', 'red;} body{display:none} :root{--x:1');
        $this->store('brand_accent_color', '#abc');

        $html = $this->website();

        $this->assertStringNotContainsString('display:none', $html);
        $this->assertStringContainsString('--brand-primary: #262D35;', $html);
        $this->assertStringContainsString('--brand-accent: #AABBCC;', $html);
    }

    #[Test]
    public function the_app_link_is_data_and_never_a_scheme_the_browser_runs(): void
    {
        foreach (["x');alert(1);('", 'javascript', 'app://', ''] as $bad) {
            $this->store('deep_link_scheme', $bad);
            $this->assertSame('thepilatesstudio', LandingSettingsVO::fromAppSettings(app(AppSettingService::class))->deepLinkScheme, $bad);
        }

        $this->store('deep_link_scheme', 'my-app');
        $this->assertSame('my-app', LandingSettingsVO::fromAppSettings(app(AppSettingService::class))->deepLinkScheme);

        $schedule = (string) file_get_contents(resource_path('views/landing/partials/_schedule.blade.php'));
        $this->assertStringContainsString('data-deep-link="{{ $s->deepLinkScheme }}://sessions/', $schedule);
        $this->assertStringNotContainsString('onclick', $schedule);
    }

    #[Test]
    public function opening_hours_are_shown_in_the_visitors_language_with_the_written_days(): void
    {
        $this->store('opening_hours_weekdays', 'Sat–Thu: 8AM–8PM');
        $this->store('opening_hours_weekends', 'Fri: Closed');

        $hours = $this->structuredData($this->website())['openingHoursSpecification'];
        $this->assertSame(['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'], $hours[0]['dayOfWeek']);
        $this->assertSame(['08:00', '20:00'], [$hours[0]['opens'], $hours[0]['closes']]);
        $this->assertCount(1, $hours);

        $this->withSession(['locale' => 'ar']);
        $this->assertStringContainsString('السبت–الخميس: 8 ص–8 م<br>الجمعة: مغلق', $this->website());
    }

    #[Test]
    public function hours_in_another_form_are_shown_unchanged_and_left_out_of_the_structured_data(): void
    {
        $this->store('opening_hours_weekdays', 'Call us');
        $this->store('opening_hours_weekends', 'By appointment');

        $html = $this->website();

        $this->assertStringContainsString('Call us<br>By appointment', $html);
        $this->assertArrayNotHasKey('openingHoursSpecification', $this->structuredData($html));
    }

    #[Test]
    public function the_search_description_is_cut_at_a_word_and_the_full_text_is_kept(): void
    {
        $text = trim(str_repeat('Reformer pilates ', 30));
        $this->store('site_description', json_encode(['en' => $text, 'ar' => 'ب']));

        $html = $this->website();
        preg_match('#<meta name="description" content="(.*?)">#', $html, $match);

        $this->assertLessThanOrEqual(LandingSettingsVO::META_DESCRIPTION_LIMIT, mb_strlen($match[1]));
        $this->assertMatchesRegularExpression('/(Reformer|pilates)…$/u', $match[1]);
        $this->assertSame($text, $this->structuredData($html)['description']);
        $this->assertSame($text, json_decode($this->setting('site_description')->value, true)['en']);
    }

    // ── Access ──────────────────────────────────────────────────────────

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function people(): array
    {
        return [
            'admin' => [['role' => UserRoleEnum::ADMIN, 'status' => UserStatusEnum::ACTIVE], true],
            'main admin' => [['role' => UserRoleEnum::MAIN_ADMIN, 'status' => UserStatusEnum::ACTIVE], true],
            'deactivated admin' => [['role' => UserRoleEnum::ADMIN, 'status' => UserStatusEnum::DEACTIVATED], false],
            'deactivated main admin' => [['role' => UserRoleEnum::MAIN_ADMIN, 'status' => UserStatusEnum::DEACTIVATED], false],
            'frozen admin' => [['role' => UserRoleEnum::ADMIN, 'status' => UserStatusEnum::FROZEN], false],
            'customer' => [['role' => UserRoleEnum::CUSTOMER, 'status' => UserStatusEnum::ACTIVE], false],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[Test]
    #[DataProvider('people')]
    public function only_active_admins_list_read_and_change_settings(array $attributes, bool $allowed): void
    {
        $user = User::factory()->create($attributes);
        $setting = $this->setting('walk_in_price');
        $versions = app(SettingFields::class)->versions($setting);
        $status = $allowed ? 200 : 403;
        $this->actingAs($user);

        $this->getJson(self::URL)->assertStatus($status);
        $this->getJson(self::URL . "/{$setting->id}")->assertStatus($status);
        $this->getJson(self::URL . "/{$setting->id}/history")->assertStatus($status);
        $this->putJson(self::URL . "/{$setting->id}", ['versions' => $versions, 'value' => 20])->assertStatus($status);
        $this->getJson('/admin/operations/packages')->assertStatus($status);

        $this->assertSame($allowed ? '20' : '16', $setting->refresh()->value);
        $this->assertSame($allowed, $user->canAccessPanel(Filament::getPanel('admin')));
    }

    #[Test]
    public function an_admin_loses_access_when_deactivated_during_a_session(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson(self::URL)->assertOk();

        $admin->update(['status' => UserStatusEnum::DEACTIVATED]);

        $this->getJson(self::URL)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    }

    // ── Filament is read-only ───────────────────────────────────────────

    #[Test]
    public function filament_shows_settings_but_has_no_way_to_write_them(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->admin()->create());
        $setting = $this->setting('walk_in_price');
        $record = ['record' => $setting->getRouteKey()];

        $this->assertSame(['index', 'view'], array_keys(AppSettingResource::getPages()));
        $this->assertFalse(AppSettingResource::canCreate());
        $this->assertFalse(AppSettingResource::canEdit($setting));
        $this->assertFalse(AppSettingResource::canDelete($setting));
        $this->assertFalse(AppSettingResource::canDeleteAny());

        Livewire::test(ListAppSettings::class)->assertOk()->assertTableActionDoesNotExist('edit')->assertTableActionDoesNotExist('delete');
        Livewire::test(ViewAppSetting::class, $record)->assertOk()->assertActionDoesNotExist('edit')->assertActionExists('openInOperations');
        Livewire::test(EditAppSetting::class, $record)->assertForbidden();
        Livewire::test(CreateAppSetting::class)->assertForbidden();
        $this->get("/admin/app-settings/{$setting->getRouteKey()}/edit")->assertNotFound();

        $this->assertSame('16', $setting->refresh()->value);
    }

    /** @return array<string, array{string, string, string}> name, MIME type, content */
    public static function refusedFiles(): array
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        return [
            'SVG' => ['logo.svg', 'image/svg+xml', $svg],
            'SVG named PNG' => ['logo.png', 'image/png', $svg],
            'HTML named JPG' => ['logo.jpg', 'image/jpeg', '<html><script>alert(1)</script></html>'],
            'GIF' => ['logo.gif', 'image/gif', "GIF89a\x01\x00\x01\x00\x00\x00\x00;"],
        ];
    }

    #[Test]
    #[DataProvider('refusedFiles')]
    public function only_real_jpg_png_and_webp_files_are_accepted(string $name, string $mime, string $content): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $setting = $this->setting('site_logo');
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);

        $this->post(self::URL . "/{$setting->id}/image", [
            'versions' => app(SettingFields::class)->versions($setting),
            'image' => new UploadedFile($path, $name, $mime, null, true),
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('image');

        @unlink($path);
        $this->assertSame($setting->value, $setting->refresh()->value);
    }

    /** The edit page is closed, but its form must not offer SVG if someone opens it again. */
    #[Test]
    public function the_filament_form_has_the_same_file_limits(): void
    {
        $form = (string) file_get_contents(app_path('Filament/Admin/Resources/AppSettings/Schemas/AppSettingForm.php'));

        $this->assertStringContainsString("acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])", $form);
        $this->assertStringContainsString('maxSize(UploadLimit::IMAGE_KILOBYTES)', $form);
    }

    // ── Mobile API ──────────────────────────────────────────────────────

    #[Test]
    public function the_public_api_returns_the_allowlist_and_hides_every_other_row(): void
    {
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
        AppSetting::factory()->create(['key' => 'payment_secret', 'value' => 'hidden', 'type' => 'string']);

        $response = $this->getJson('/api/v1/public/app-settings')->assertOk();

        $this->assertEqualsCanonicalizing(app(SettingCatalog::class)->publicKeys(), array_column($response->json('data'), 'key'));
        $this->assertCount(41, $response->json('data'));
        $this->assertSame(['key', 'value', 'description'], array_keys($response->json('data.0')));
        $this->getJson('/api/v1/public/app-settings/payment_secret')->assertNotFound()->assertJsonPath('code', 'APP_SETTING_NOT_FOUND');
        $this->getJson('/api/v1/public/app-settings/walk_in_price')->assertOk()->assertJsonPath('data.value', '16');
    }

    #[Test]
    public function a_setting_is_private_unless_it_is_marked_public(): void
    {
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
        $defaults = config('app_settings.defaults');
        $index = array_search('walk_in_price', array_column($defaults, 'key'), true);
        unset($defaults[$index]['public']);
        config(['app_settings.defaults' => $defaults]);
        $this->app->forgetInstance(SettingCatalog::class);

        $this->getJson('/api/v1/public/app-settings/walk_in_price')->assertNotFound();
        $this->assertNotContains('walk_in_price', array_column($this->getJson('/api/v1/public/app-settings')->json('data'), 'key'));
    }

    // ── HTTP statuses ───────────────────────────────────────────────────

    #[Test]
    public function json_errors_keep_their_own_status(): void
    {
        $this->getJson(self::URL)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHORIZED');

        Route::middleware('web')->group(function (): void {
            Route::get('/_test/419', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
            Route::get('/_test/413', fn () => abort(413));
            Route::get('/_test/429', fn () => abort(429, headers: ['Retry-After' => '30']));
            Route::get('/_test/503', fn () => throw new ServiceUnavailableHttpException(null, 'down'));
            Route::get('/_test/400', fn () => throw new BadRequestException('bad'));
            Route::get('/_test/500', fn () => throw new \RuntimeException('boom'));
        });

        foreach ([419 => 'CSRF_TOKEN_MISMATCH', 413 => 'PAYLOAD_TOO_LARGE', 429 => 'TOO_MANY_REQUESTS', 503 => 'SERVICE_UNAVAILABLE', 500 => 'INTERNAL_SERVER_ERROR'] as $status => $code) {
            $this->getJson("/_test/{$status}")
                ->assertStatus($status)
                ->assertJsonPath('success', false)
                ->assertJsonPath('code', $code)
                ->assertJsonPath('status_code', $status);
        }

        $this->getJson('/_test/400')->assertStatus(400);
        $this->getJson('/_test/429')->assertHeader('Retry-After', '30');
    }
}
