<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Services\AppSetting\AppSettingService;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingRules;
use App\Services\Waitlist\WaitlistSettings;
use Database\Seeders\AppSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** AppSettingService: each stored text in its PHP type, and one definition behind every reader. */
final class AppSettingTypedValuesTest extends TestCase
{
    use RefreshDatabase;

    private function service(): AppSettingService
    {
        return app(AppSettingService::class);
    }

    private function store(string $key, string $value, string $type = 'string'): void
    {
        AppSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type]);
    }

    /** @return array<string, array{string, string, mixed}> type, stored, expected; DEFAULT = falls back */
    public static function values(): array
    {
        return [
            'string' => ['string', ' as is ', ' as is '],
            'empty string' => ['string', '', ''],
            'true' => ['boolean', 'true', true],
            'false' => ['boolean', 'false', false],
            '0' => ['boolean', '0', false],
            'blank boolean' => ['boolean', '', 'DEFAULT'],
            'invalid boolean' => ['boolean', 'maybe', 'DEFAULT'],
            'integer' => ['number', '45', 45],
            'decimal' => ['number', '1.5', 1.5],
            'zero' => ['number', '0', 0],
            'blank number' => ['number', '', 'DEFAULT'],
            'invalid number' => ['number', '12 USD', 'DEFAULT'],
            'json' => ['json', '{"a":1}', ['a' => 1]],
            'invalid json' => ['json', '{"a":', 'DEFAULT'],
            'image' => ['image', 'app-settings/a.webp', 'app-settings/a.webp'],
            'blank image' => ['image', '', 'DEFAULT'],
            'color' => ['hex_color', '#a1b2c3', '#A1B2C3'],
            'short color' => ['hex_color', '#abc', '#AABBCC'],
            'invalid color' => ['hex_color', 'red', 'DEFAULT'],
        ];
    }

    #[Test]
    #[DataProvider('values')]
    public function each_type_is_converted_and_unreadable_text_gives_the_default(string $type, string $stored, mixed $expected): void
    {
        $this->store('custom', $stored, $type);

        $this->assertSame($expected, $this->service()->get('custom', 'DEFAULT'));
        $this->assertSame($stored, $this->service()->raw('custom'));
    }

    #[Test]
    public function a_missing_row_gives_the_default(): void
    {
        $this->assertNull($this->service()->raw('walk_in_price'));
        $this->assertSame('mine', $this->service()->get('walk_in_price', 'mine'));
        $this->assertSame(16, $this->service()->value('walk_in_price'));
        $this->assertNull($this->service()->value('unknown'));
        $this->assertNull($this->service()->getTranslated('site_name'));
    }

    #[Test]
    public function a_known_key_is_read_by_its_definition_even_if_the_type_column_is_wrong(): void
    {
        $this->store('waitlist_join_requires_credits', 'false', 'string');

        $this->assertFalse($this->service()->get('waitlist_join_requires_credits'));
    }

    #[Test]
    public function translated_text_falls_back_to_english_and_plain_text_still_works(): void
    {
        $this->store('site_name', '{"en":"Studio","ar":"استوديو"}', 'json');
        $this->assertSame('استوديو', $this->service()->getTranslated('site_name', 'ar'));

        $this->store('site_name', '{"en":"Studio","ar":""}', 'json');
        $this->assertSame('Studio', $this->service()->getTranslated('site_name', 'ar'));

        $this->store('site_name', 'Plain', 'string');
        $this->assertSame('Plain', $this->service()->getTranslated('site_name', 'ar'));
    }

    #[Test]
    public function the_waiting_list_reads_stored_values_and_falls_back_to_the_definition(): void
    {
        $settings = app(WaitlistSettings::class);
        $this->assertSame([30, 60, true, 5, true], [$settings->responseMinutes(), $settings->travelBufferMinutes(), $settings->joinRequiresCredits(), $settings->maxActivePerUser(), $settings->allowInsideCancellationWindow()]);

        $this->store('waitlist_response_minutes', '45', 'number');
        $this->store('waitlist_travel_buffer_minutes', 'soon', 'number');
        $this->store('waitlist_join_requires_credits', 'false', 'boolean');
        $this->store('waitlist_max_active_per_user', '0', 'number');
        $this->store('waitlist_allow_inside_cancellation_window', '', 'boolean');

        $this->assertSame([45, 60, false, 0, true], [$settings->responseMinutes(), $settings->travelBufferMinutes(), $settings->joinRequiresCredits(), $settings->maxActivePerUser(), $settings->allowInsideCancellationWindow()]);
    }

    #[Test]
    public function every_definition_is_complete_valid_and_stored_with_its_own_type(): void
    {
        Storage::fake('public');
        $this->seed(AppSettingSeeder::class);
        $catalog = app(SettingCatalog::class);
        $defaults = config('app_settings.defaults');

        $this->assertCount(41, $defaults);
        $this->assertCount(41, array_unique(array_column($defaults, 'key')));
        $this->assertSame(41, AppSetting::query()->count());

        foreach ($catalog->all() as $key => $definition) {
            $row = AppSetting::query()->where('key', $key)->sole();

            $this->assertSame($definition->kind->storageType(), $row->type, $key);
            $this->assertContains($definition->group, SettingCatalog::GROUPS, $key);
            $this->assertTrue(app(SettingRules::class)->accepts($definition, $definition->default), $key);
            $this->assertEquals($definition->name, $row->getTranslations('name'), $key);
            $this->assertEquals($definition->description, $row->getTranslations('description'), $key);
            $this->assertSame(['en', 'ar'], array_keys(array_filter($definition->name)), $key);
            $this->assertNotSame("dashboard.operations_ui.settings.used_in.{$definition->usedIn}", __("dashboard.operations_ui.settings.used_in.{$definition->usedIn}"), $key);
        }

        $this->assertSame(['cta_subtitle'], array_keys(array_filter($catalog->all(), fn ($definition) => ! $definition->inUse)));
    }
}
