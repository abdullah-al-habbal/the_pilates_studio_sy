<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Http\Resources\Api\V1\AppSettingResource;
use App\Models\AppSetting;
use App\Models\Language;
use App\Models\User;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingFields;
use App\Services\AppSetting\SettingValueCodec;
use Database\Seeders\AppSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Settings tab of the Operation Panel: business names, typed editing, and stored formats that the
 * website, the booking code and the mobile app keep understanding.
 */
final class OperationsAppSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/settings';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        $this->seed(AppSettingSeeder::class);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function setting(string $key): AppSetting
    {
        return AppSetting::query()->where('key', $key)->firstOrFail();
    }

    /** @param array<string, string> $query */
    private function list(array $query = [])
    {
        return $this->getJson(self::URL . '?' . http_build_query($query))->assertOk();
    }

    #[Test]
    public function the_server_returns_one_group_at_a_time_in_catalog_order(): void
    {
        $first = $this->list()->assertJsonPath('meta.group', 'studio')->assertJsonPath('meta.total', 9);
        $this->assertSame('site_name', $first->json('data.0.key'));
        $this->assertSame(
            ['studio' => 9, 'website' => 17, 'branding' => 3, 'social' => 4, 'bookings' => 6, 'system' => 2],
            array_column($first->json('meta.groups'), 'count', 'key'),
        );

        $social = $this->list(['group' => 'social'])->json('data');
        $this->assertSame(['social_instagram', 'social_facebook', 'social_twitter', 'social_youtube'], array_column($social, 'key'));

        $this->getJson(self::URL . '?group=nope')->assertJsonValidationErrors('group');
        $this->getJson(self::URL . '?search=' . str_repeat('a', 101))->assertJsonValidationErrors('search');
    }

    /** @return array<string, array{string, string}> */
    public static function searches(): array
    {
        return [
            'English name, any case' => ['sTuDiO LOGO', 'site_logo'],
            'words in any order' => ['logo studio', 'site_logo'],
            'Arabic in an English panel' => ['شعار', 'site_logo'],
            'Arabic without hamza' => ['الوان', 'brand_primary_color'],
            'Arabic with ه for ة' => ['صفحه فيسبوك', 'social_facebook'],
            'Arabic without diacritics' => ['فعالة', 'waitlist_join_requires_credits'],
            'description' => ['reach the studio before', 'waitlist_travel_buffer_minutes'],
            'group name' => ['social media', 'social_youtube'],
        ];
    }

    #[Test]
    #[DataProvider('searches')]
    public function the_server_searches_names_texts_and_groups_in_both_languages(string $search, string $expected): void
    {
        $response = $this->list(['search' => $search, 'group' => 'system'])->assertJsonPath('meta.group', null);

        $this->assertContains($expected, array_column($response->json('data'), 'key'));
        $this->assertLessThan(41, $response->json('meta.total'));
        $this->assertCount($response->json('meta.total'), $response->json('data'));
    }

    #[Test]
    public function a_setting_is_found_by_its_key(): void
    {
        $this->list(['search' => 'walk_in_price'])->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.key', 'walk_in_price');
    }

    #[Test]
    public function a_search_without_a_match_is_empty_and_wildcards_are_plain_text(): void
    {
        foreach (['zzzz', '%', 'w_lk', 'logo zzzz'] as $search) {
            $this->list(['search' => $search])->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);
        }
    }

    /** @param array<string, mixed> $body */
    private function save(string $key, array $body)
    {
        $setting = $this->setting($key);

        return $this->putJson(self::URL . "/{$setting->id}", $body + ['versions' => $this->versions($setting)]);
    }

    /** @return array<string, string> */
    private function versions(AppSetting $setting): array
    {
        return app(SettingFields::class)->versions($setting);
    }

    #[Test]
    public function the_catalog_covers_exactly_the_default_settings(): void
    {
        $this->assertEqualsCanonicalizing(
            array_column(config('app_settings.defaults'), 'key'),
            array_keys(app(SettingCatalog::class)->all()),
        );
    }

    #[Test]
    public function every_setting_has_a_name_description_and_group_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $items = collect(SettingCatalog::GROUPS)->flatMap(fn (string $group) => $this->list(['group' => $group])->json('data'));

            $this->assertCount(41, $items);

            foreach ($items as $item) {
                $this->assertSame($this->setting($item['key'])->getTranslation('name', $locale, false), $item['name']);
                $this->assertNotEmpty($item['name'], $item['key']);
                $this->assertNotEmpty($item['descriptions'][$locale], $item['key']);
                $this->assertStringNotContainsString('JSON', $item['description']);
                $this->assertNotSame('other', $item['group']);
                $this->assertStringNotContainsString('dashboard.', $item['used_in'] . $item['unit']);

                if ($item['kind'] === 'toggle') {
                    $this->assertNotEmpty($item['on_text'], $item['key']);
                    $this->assertNotEmpty($item['off_text'], $item['key']);
                }

                if ($item['needs_confirmation']) {
                    $this->assertNotEmpty($item['warning'], $item['key']);
                }
            }
        }
    }

    #[Test]
    public function a_default_value_survives_decoding_and_encoding_unchanged(): void
    {
        $codec = app(SettingValueCodec::class);

        foreach (app(SettingCatalog::class)->all() as $key => $definition) {
            $stored = $this->setting($key)->value;

            $this->assertSame($stored, $codec->encode($definition, $codec->decode($definition, $stored), $stored), $key);
        }
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function validValues(): array
    {
        return [
            'hours' => ['opening_hours_weekdays', 'Sun–Thu: 8AM–8PM', 'Sun–Thu: 8AM–8PM'],
            'hours typed in Arabic' => ['opening_hours_weekdays', 'الأحد-الخميس: 8 ص - 8 م', 'Sun–Thu: 8AM–8PM'],
            'email' => ['contact_email', 'new@example.com', 'new@example.com'],
            'phone' => ['contact_phone', '+963 11 123 4567', '+963 11 123 4567'],
            'translated text' => ['site_name', ['en' => 'New/Name', 'ar' => 'اسم جديد'], '{"en":"New/Name","ar":"اسم جديد"}'],
            'number' => ['waitlist_response_minutes', '45', '45'],
            'zero means no limit' => ['waitlist_max_active_per_user', 0, '0'],
            'switch off' => ['waitlist_join_requires_credits', false, 'false'],
            'switch on' => ['maintenance_mode', true, 'true'],
            'color' => ['brand_primary_color', '#aabbcc', '#AABBCC'],
            'short color' => ['brand_primary_color', '#abc', '#AABBCC'],
            'one language only' => ['site_name', ['en' => 'Only English changed'], '{"en":"Only English changed","ar":"بيلاتس ستوديو سوريا"}'],
            'cleared social link keeps its icon' => ['social_instagram', '', '{"url":"","icon":"instagram"}'],
            'social link keeps its icon' => ['social_instagram', 'https://instagram.com/new', '{"url":"https://instagram.com/new","icon":"instagram"}'],
            'link prefix' => ['deep_link_scheme', 'my-app', 'my-app'],
        ];
    }

    #[Test]
    #[DataProvider('validValues')]
    public function a_valid_value_is_stored_in_the_format_consumers_read(string $key, mixed $value, string $stored): void
    {
        $this->save($key, ['value' => $value])->assertOk()->assertJsonPath('data.key', $key);

        $this->assertSame($stored, $this->setting($key)->value);
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function invalidValues(): array
    {
        return [
            'not a color' => ['brand_primary_color', 'not-a-color', 'value'],
            'color with a trailing line break' => ['brand_primary_color', "#AABBCC\nx", 'value'],
            'negative price' => ['walk_in_price', '-5', 'value'],
            'decimal price' => ['walk_in_price', '5.7', 'value'],
            'zero price' => ['walk_in_price', 0, 'value'],
            'minutes over a day' => ['waitlist_response_minutes', 1441, 'value'],
            'list as translated text' => ['site_name', [1, 2], 'value'],
            'missing Arabic' => ['site_name', ['en' => 'Name', 'ar' => ''], 'value.ar'],
            'hours without days' => ['opening_hours_weekdays', '8AM–8PM', 'value'],
            'reserved link prefix' => ['deep_link_scheme', 'JavaScript', 'value'],
            'markup as a color' => ['brand_primary_color', 'red;}</style>', 'value'],
            'cleared value that is needed' => ['contact_email', '', 'value'],
            'plain text as a link' => ['social_instagram', 'instagram', 'value'],
            'script link' => ['social_instagram', 'javascript:alert(1)', 'value'],
            'bad email' => ['contact_email', 'nobody', 'value'],
            'bad phone' => ['contact_phone', 'call us', 'value'],
            'prefix with ://' => ['deep_link_scheme', 'app://', 'value'],
            'switch text' => ['maintenance_mode', 'maybe', 'value'],
            'empty text' => ['opening_hours_weekdays', '', 'value'],
            'text for an image' => ['site_logo', 'app-settings/x.webp', 'value'],
        ];
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function an_invalid_value_is_refused_beside_its_field(string $key, mixed $value, string $field): void
    {
        $before = $this->setting($key)->value;

        $this->save($key, ['value' => $value])->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame($before, $this->setting($key)->value);
    }

    #[Test]
    public function the_limits_appear_in_the_error_in_the_panel_language(): void
    {
        $this->withSession(['locale' => 'ar']);

        $this->save('waitlist_response_minutes', ['value' => 0])
            ->assertJsonPath('errors.value.0', 'أدخل عددًا من 1 إلى 1440.');
    }

    #[Test]
    public function a_language_the_panel_does_not_edit_is_kept(): void
    {
        $this->setting('site_name')->update(['value' => '{"en":"A","ar":"ب","fr":"C"}']);

        $this->save('site_name', ['value' => ['en' => 'New', 'ar' => 'جديد']])->assertOk();

        $this->assertSame('{"en":"New","ar":"جديد","fr":"C"}', $this->setting('site_name')->value);
    }

    #[Test]
    public function the_help_text_is_edited_per_language_and_the_name_is_not_editable(): void
    {
        $this->save('contact_email', [
            'value' => 'a@example.com',
            'name' => ['en' => 'Hacked'],
            'key' => 'hacked',
            'description' => ['en' => 'New help', 'ar' => ''],
        ])->assertOk();

        $setting = $this->setting('contact_email');
        $this->assertSame(['en' => 'New help'], $setting->getTranslations('description'));
        $this->assertSame('Contact Email', $setting->getTranslation('name', 'en'));
    }

    #[Test]
    public function an_outdated_version_is_refused_and_names_the_changed_field(): void
    {
        $setting = $this->setting('walk_in_price');
        $seen = $this->versions($setting);
        $setting->update(['value' => '20']);

        $this->putJson(self::URL . "/{$setting->id}", ['versions' => $seen, 'value' => 25])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SETTING_CONFLICT')
            ->assertJsonPath('errors.current.value', 20)
            ->assertJsonPath('errors.fields', ['value'])
            ->assertJsonPath('message', 'Someone else has just changed: Value. Nothing was saved. Load their version, or save again to replace it with yours.')
            ->assertJsonPath('errors.current.versions', $this->versions($setting->refresh()));

        $this->assertSame('20', $setting->refresh()->value);
    }

    #[Test]
    public function replacing_an_image_stores_the_new_file_and_removes_the_old_one(): void
    {
        $setting = $this->setting('hero_image');
        $old = $setting->value;
        Storage::disk('public')->assertExists($old);

        $response = $this->post(self::URL . "/{$setting->id}/image", [
            'versions' => $this->versions($setting),
            'image' => UploadedFile::fake()->image('new.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $new = $setting->refresh()->value;
        $this->assertNotSame($old, $new);
        $this->assertStringStartsWith('app-settings/hero-image/', $new);
        Storage::disk('public')->assertExists($new);
        Storage::disk('public')->assertMissing($old);
        $response->assertJsonPath('data.image_url', Storage::disk('public')->url($new));
        $this->get('/')->assertOk()->assertSee(Storage::disk('public')->url($new), false);
    }

    #[Test]
    public function a_refused_image_change_leaves_no_file_behind(): void
    {
        $setting = $this->setting('hero_image');
        $files = Storage::disk('public')->allFiles();
        $send = fn (UploadedFile $file, array $versions) => $this->post(
            self::URL . "/{$setting->id}/image",
            ['versions' => $versions, 'image' => $file],
            ['Accept' => 'application/json'],
        );

        $send(UploadedFile::fake()->image('new.png'), ['value' => 'outdated'])->assertStatus(409);
        $send(UploadedFile::fake()->create('file.pdf', 10, 'application/pdf'), $this->versions($setting))->assertJsonValidationErrors('image');
        $send(UploadedFile::fake()->image('big.png')->size(5121), $this->versions($setting))->assertJsonValidationErrors('image');

        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertSame($setting->value, $setting->refresh()->value);
    }

    #[Test]
    public function an_unknown_key_is_listed_read_only(): void
    {
        $setting = AppSetting::factory()->create(['key' => 'custom_thing', 'value' => 'x', 'type' => 'string']);

        $this->getJson(self::URL . "/{$setting->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Custom Thing')
            ->assertJsonPath('data.group', 'other')
            ->assertJsonPath('data.editable', false);

        $this->save('custom_thing', ['value' => 'y'])->assertUnprocessable()->assertJsonPath('code', 'SETTING_READ_ONLY');
        $this->assertSame('x', $setting->refresh()->value);
    }

    #[Test]
    public function only_admins_reach_the_settings(): void
    {
        $setting = $this->setting('walk_in_price');
        $url = self::URL . "/{$setting->id}";

        $this->actingAs(User::factory()->create(['role' => UserRoleEnum::CUSTOMER->value]));
        $this->getJson(self::URL)->assertForbidden();
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['versions' => $this->versions($setting), 'value' => 1])->assertForbidden();
        $this->postJson("{$url}/image")->assertForbidden();

        auth()->logout();
        $this->getJson(self::URL)->assertUnauthorized();

        $this->assertSame('16', $setting->refresh()->value);
    }

    #[Test]
    public function there_is_no_create_or_delete_route_and_ids_are_numeric(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.operations.settings.'))
            ->map(fn ($route) => $route->getName())->sort()->values()->all();

        $this->assertSame(array_map(fn ($name) => "admin.operations.settings.{$name}", ['history', 'image', 'index', 'show', 'update']), $routes);
        $this->postJson(self::URL)->assertMethodNotAllowed()->assertJsonPath('code', 'METHOD_NOT_ALLOWED');
        $this->deleteJson(self::URL . '/' . $this->setting('site_name')->id)->assertMethodNotAllowed();
        $this->assertSame(41, AppSetting::query()->count());
        $this->getJson(self::URL . '/abc')->assertNotFound();
        $this->getJson(self::URL . '/999999')->assertNotFound();
        $this->getJson(self::URL . '/99999999999999999999999')->assertNotFound();
        $this->putJson(self::URL . '/999999', ['versions' => ['value' => 'x']])->assertNotFound();
    }

    #[Test]
    public function the_mobile_response_has_no_new_fields(): void
    {
        $this->assertSame(
            ['key', 'value', 'description'],
            array_keys((new AppSettingResource($this->setting('site_name')))->resolve()),
        );
    }

    #[Test]
    public function seeding_again_keeps_admin_values_and_fills_only_missing_texts(): void
    {
        $this->setting('walk_in_price')->update(['value' => '99', 'description' => ['en' => 'Mine'], 'name' => null]);

        $this->seed(AppSettingSeeder::class);

        $setting = $this->setting('walk_in_price');
        $this->assertSame('99', $setting->value);
        $this->assertSame('Mine', $setting->getTranslation('description', 'en'));
        $this->assertNotEmpty($setting->getTranslation('description', 'ar'));
        $this->assertSame('Single Class Price Without a Package', $setting->getTranslation('name', 'en'));
        $this->assertSame(41, AppSetting::query()->count());
    }

    /** The column exists already, so up() runs no ALTER and the test transaction stays intact. */
    #[Test]
    public function the_migration_fills_missing_names_and_never_changes_values_or_edited_texts(): void
    {
        $originalAr = 'رابط فيسبوك وأيقونته (JSON فيه url وicon)';
        DB::table('app_settings')->update(['name' => null]);
        DB::table('app_settings')->where('key', 'site_name')->update(['name' => json_encode(['en' => 'Kept'])]);
        $this->setting('social_facebook')->update(['description' => ['en' => 'Edited by an admin', 'ar' => $originalAr]]);
        $values = DB::table('app_settings')->orderBy('id')->pluck('value', 'key')->all();

        (require base_path('database/migrations/2026_12_18_000100_add_name_to_app_settings_table.php'))->up();

        $this->assertSame($values, DB::table('app_settings')->orderBy('id')->pluck('value', 'key')->all());
        $this->assertSame(['en' => 'Kept'], $this->setting('site_name')->getTranslations('name'));
        $this->assertSame(
            ['en' => 'Edited by an admin', 'ar' => 'رابط صفحة الاستوديو على فيسبوك'],
            $this->setting('social_facebook')->getTranslations('description'),
        );

        foreach (config('app_settings.defaults') as $default) {
            if ($default['key'] !== 'site_name') {
                $this->assertEquals($default['name'], $this->setting($default['key'])->getTranslations('name'));
            }
        }
    }

    #[Test]
    public function the_migration_rewrites_every_text_the_project_ever_shipped(): void
    {
        $migration = require base_path('database/migrations/2026_12_18_000100_add_name_to_app_settings_table.php');
        $texts = (new \ReflectionClassConstant($migration, 'DESCRIPTIONS'))->getValue();
        $defaults = array_column(config('app_settings.defaults'), null, 'key');
        $checked = 0;

        foreach ($texts as $key => $locales) {
            foreach ($locales as $locale => [$new, $shipped]) {
                $this->assertSame($defaults[$key]['description'][$locale], $new, "{$key}.{$locale}");

                foreach ($shipped as $old) {
                    DB::table('app_settings')->where('key', $key)->update(['description' => json_encode([$locale => $old], JSON_UNESCAPED_UNICODE)]);
                    $migration->up();
                    $this->assertSame($new, $this->setting($key)->getTranslation('description', $locale), $old);
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(40, $checked);

        // The same words in other letter case were typed by an admin.
        $this->setting('site_name')->update(['description' => ['en' => 'SITE NAME']]);
        $migration->up();
        $this->assertSame('SITE NAME', $this->setting('site_name')->getTranslation('description', 'en'));
    }

    #[Test]
    public function every_text_the_settings_script_uses_is_translated(): void
    {
        $script = (string) file_get_contents(public_path('js/operations/modules/settings.js'));
        preg_match_all('/\bt\(\s*"([a-z_.]+)"/', $script, $matches);
        $keys = array_unique([...$matches[1], 'on', 'off', 'english', 'arabic', 'replace_image', 'upload_image', 'image_current',
            'image_new', 'not_set', 'purpose', 'current_value', 'used_in_label', 'updated_at', ...array_map(fn ($g) => "groups.{$g}", SettingCatalog::GROUPS),
            ...array_map(fn ($field) => "fields.{$field}", ['value', 'value_en', 'value_ar', 'description_en', 'description_ar'])]);

        $this->assertGreaterThan(30, count($keys));

        foreach ($keys as $key) {
            foreach (['en', 'ar'] as $locale) {
                $full = "dashboard.operations_ui.settings.{$key}";
                $this->assertNotSame($full, trans($full, [], $locale), "{$locale}: {$key}");
            }
        }
    }
}
