<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\AppSettingAudit;
use App\Models\Language;
use App\Models\User;
use App\Services\AppSetting\SettingFields;
use App\Services\Log\LoggingService;
use Database\Seeders\AppSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/** Saving only what changed, field-level conflicts, the history, and failures after the save. */
final class AppSettingChangesTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/settings';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        $this->seed(AppSettingSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function setting(string $key): AppSetting
    {
        return AppSetting::query()->where('key', $key)->firstOrFail();
    }

    /** @param array<string, mixed> $body */
    private function save(AppSetting $seen, array $body): TestResponse
    {
        return $this->putJson(self::URL . "/{$seen->id}", $body + ['versions' => app(SettingFields::class)->versions($seen)]);
    }

    private function upload(AppSetting $seen, UploadedFile $file): TestResponse
    {
        return $this->post(
            self::URL . "/{$seen->id}/image",
            ['versions' => app(SettingFields::class)->versions($seen), 'image' => $file],
            ['Accept' => 'application/json'],
        );
    }

    // ── Help text only ──────────────────────────────────────────────────

    #[Test]
    public function editing_only_the_help_text_never_changes_the_value(): void
    {
        foreach (['#abc', '#AABBCC', 'not a color', ''] as $stored) {
            $this->setting('brand_primary_color')->update(['value' => $stored]);

            $this->save($this->setting('brand_primary_color'), ['description' => ['en' => "Help for [{$stored}]"]])->assertOk();

            $this->assertSame($stored, $this->setting('brand_primary_color')->value);
            $this->assertSame("Help for [{$stored}]", $this->setting('brand_primary_color')->getTranslation('description', 'en'));
        }
    }

    #[Test]
    public function an_unreadable_stored_value_is_reported_and_not_replaced_by_a_guess(): void
    {
        $bad = [
            'brand_primary_color' => 'not a color', 'brand_accent_color' => '', 'walk_in_price' => '16.5', 'maintenance_mode' => 'maybe',
            'social_instagram' => 'https://instagram.com/plain-text', 'opening_hours_weekdays' => 'Every day', 'site_name' => '{"en":"cut',
        ];

        foreach ($bad as $key => $stored) {
            $this->setting($key)->update(['value' => $stored]);

            $this->getJson(self::URL . "/{$this->setting($key)->id}")->assertOk()->assertJsonPath('data.invalid_value', $stored);
        }

        $this->getJson(self::URL . "/{$this->setting('brand_primary_color')->id}")->assertJsonPath('data.value', null);
        $this->setting('brand_primary_color')->update(['value' => '#abc']);
        $this->getJson(self::URL . "/{$this->setting('brand_primary_color')->id}")
            ->assertJsonPath('data.invalid_value', null)
            ->assertJsonPath('data.value', '#AABBCC');
    }

    #[Test]
    public function a_new_database_has_no_invalid_values(): void
    {
        foreach (AppSetting::query()->get() as $setting) {
            $this->getJson(self::URL . "/{$setting->id}")->assertOk()->assertJsonPath('data.invalid_value', null);
        }
    }

    // ── Two admins ──────────────────────────────────────────────────────

    #[Test]
    public function admins_who_edit_different_fields_do_not_block_or_overwrite_each_other(): void
    {
        $seen = $this->setting('site_name');

        $this->save($seen, ['value' => ['en' => 'First admin']])->assertOk();
        $this->save($seen, ['value' => ['ar' => 'الثاني']])->assertOk();
        $this->save($seen, ['description' => ['en' => 'Third admin']])->assertOk();

        $setting = $this->setting('site_name');
        $this->assertSame('{"en":"First admin","ar":"الثاني"}', $setting->value);
        $this->assertSame('Third admin', $setting->getTranslation('description', 'en'));
        $this->assertSame('اسم الاستوديو', $setting->getTranslation('description', 'ar'));
    }

    #[Test]
    public function a_conflict_names_every_field_both_admins_changed_and_saves_nothing(): void
    {
        $seen = $this->setting('walk_in_price');
        $this->save($seen, ['value' => 20, 'description' => ['en' => 'Theirs', 'ar' => 'لهم']])->assertOk();

        $this->save($seen, ['description' => ['en' => 'Mine']])
            ->assertStatus(409)
            ->assertJsonPath('errors.fields', ['description_en'])
            ->assertJsonPath('errors.current.descriptions.en', 'Theirs');

        $this->save($seen, ['value' => 25, 'description' => ['en' => 'Mine']])
            ->assertStatus(409)
            ->assertJsonPath('errors.fields', ['value', 'description_en'])
            ->assertJsonPath('errors.current.value', 20);

        $setting = $this->setting('walk_in_price');
        $this->assertSame(['20', 'Theirs', 'لهم'], [$setting->value, ...array_values($setting->getTranslations('description'))]);
    }

    #[Test]
    public function saving_again_with_the_returned_version_replaces_only_the_named_field(): void
    {
        $seen = $this->setting('walk_in_price');
        $this->save($seen, ['value' => 20, 'description' => ['ar' => 'لهم']])->assertOk();

        $versions = $this->save($seen, ['value' => 25])->assertStatus(409)->json('errors.current.versions');
        $this->save($seen, ['value' => 25, 'versions' => $versions])->assertOk();

        $this->assertSame('25', $this->setting('walk_in_price')->value);
        $this->assertSame('لهم', $this->setting('walk_in_price')->getTranslation('description', 'ar'));
    }

    #[Test]
    public function the_same_change_twice_is_not_a_conflict_and_is_recorded_once(): void
    {
        $seen = $this->setting('walk_in_price');

        $this->save($seen, ['value' => 20])->assertOk();
        $this->save($seen, ['value' => 20])->assertOk();

        $this->assertSame(1, AppSettingAudit::query()->count());
    }

    #[Test]
    public function a_changed_field_without_its_version_is_refused(): void
    {
        $this->save($this->setting('walk_in_price'), ['value' => 20, 'versions' => ['description_en' => 'x']])->assertStatus(409);
        $this->putJson(self::URL . "/{$this->setting('walk_in_price')->id}", ['value' => 20])->assertJsonValidationErrors('versions');

        $this->assertSame('16', $this->setting('walk_in_price')->value);
    }

    #[Test]
    public function an_image_replaced_meanwhile_is_a_conflict_and_the_refused_file_is_removed(): void
    {
        $seen = $this->setting('hero_image');
        $this->upload($seen, UploadedFile::fake()->image('a.png'))->assertOk();
        $files = Storage::disk('public')->allFiles();

        $this->upload($seen, UploadedFile::fake()->image('b.png'))->assertStatus(409)->assertJsonPath('errors.fields', ['value']);

        $this->assertSame($files, Storage::disk('public')->allFiles());
    }

    // ── History ─────────────────────────────────────────────────────────

    #[Test]
    public function every_change_is_recorded_with_who_when_and_both_texts(): void
    {
        $this->save($this->setting('walk_in_price'), ['value' => 18, 'description' => ['en' => 'New help']])->assertOk();

        $audit = AppSettingAudit::query()->sole();
        $this->assertSame('walk_in_price', $audit->setting_key);
        $this->assertSame($this->admin->id, $audit->changed_by);
        $this->assertEquals(['value' => '16', 'description_en' => 'Price of one class without a package, in the base currency'], $audit->old_values);
        $this->assertEquals(['value' => '18', 'description_en' => 'New help'], $audit->new_values);
        $this->assertNotNull($audit->changed_at);
        $this->assertNotEmpty($audit->ip);
    }

    #[Test]
    public function an_image_change_records_paths_and_refused_changes_record_nothing(): void
    {
        $old = $this->setting('hero_image')->value;
        $this->upload($this->setting('hero_image'), UploadedFile::fake()->image('a.png'))->assertOk();

        $audit = AppSettingAudit::query()->sole();
        $this->assertSame(['value' => $old], $audit->old_values);
        $this->assertSame(['value' => $this->setting('hero_image')->value], $audit->new_values);

        $this->save($this->setting('walk_in_price'), ['value' => -1])->assertUnprocessable();
        $this->save($this->setting('walk_in_price'), ['value' => 5, 'versions' => ['value' => 'old']])->assertStatus(409);
        $this->assertSame(1, AppSettingAudit::query()->count());
    }

    #[Test]
    public function the_change_and_its_history_are_saved_together_or_not_at_all(): void
    {
        $files = Storage::disk('public')->allFiles();
        $before = $this->setting('hero_image')->value;
        AppSettingAudit::creating(fn () => throw new RuntimeException('history is down'));

        $this->upload($this->setting('hero_image'), UploadedFile::fake()->image('a.png'))->assertStatus(500);

        $this->assertSame($before, $this->setting('hero_image')->value);
        $this->assertSame($files, Storage::disk('public')->allFiles());
    }

    #[Test]
    public function the_history_is_shown_in_plain_words_newest_first(): void
    {
        $this->save($this->setting('maintenance_mode'), ['value' => true])->assertOk();
        $this->save($this->setting('maintenance_mode'), ['value' => false])->assertOk();

        $this->getJson(self::URL . "/{$this->setting('maintenance_mode')->id}/history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.changed_by', $this->admin->fullname)
            ->assertJsonPath('data.0.changes', [['field' => 'value', 'label' => 'Value', 'old' => 'On', 'new' => 'Off']])
            ->assertJsonMissing(['ip' => '127.0.0.1']);

        $this->getJson(self::URL . '/999999/history')->assertNotFound();
    }

    #[Test]
    public function the_history_is_append_only_and_survives_the_deletion_of_its_setting(): void
    {
        $this->save($this->setting('walk_in_price'), ['value' => 18])->assertOk();
        $audit = AppSettingAudit::query()->sole();

        foreach ([fn () => $audit->update(['setting_key' => 'x']), fn () => $audit->delete()] as $change) {
            try {
                $change();
                $this->fail('The history was changed.');
            } catch (LogicException) {
            }
        }

        $this->setting('walk_in_price')->delete();
        $this->assertSame('walk_in_price', AppSettingAudit::query()->sole()->setting_key);
    }

    // ── After the save ──────────────────────────────────────────────────

    #[Test]
    public function a_broken_log_does_not_turn_a_saved_change_into_an_error(): void
    {
        $this->mock(LoggingService::class, function ($mock): void {
            $mock->shouldReceive('warning')->andThrow(new RuntimeException('disk full'));
            $mock->shouldReceive('error')->andThrow(new RuntimeException('disk full'));
        });
        $old = $this->setting('hero_image')->value;
        $errorLog = ini_set('error_log', $fallback = tempnam(sys_get_temp_dir(), 'log'));

        try {
            $this->upload($this->setting('hero_image'), UploadedFile::fake()->image('a.png'))->assertOk();
            $this->assertStringContainsString('disk full', (string) file_get_contents($fallback));
        } finally {
            ini_set('error_log', (string) $errorLog);
            unlink($fallback);
        }

        // The steps after the failed one still ran.
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($this->setting('hero_image')->value);
        $this->assertSame(1, AppSettingAudit::query()->count());
    }

    #[Test]
    public function a_change_is_also_written_to_the_log_without_its_values(): void
    {
        Log::spy();

        $this->save($this->setting('walk_in_price'), ['value' => 18])->assertOk();

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'App setting changed'
            && $context['key'] === 'walk_in_price'
            && $context['actor_id'] === $this->admin->id
            && $context['fields'] === ['value'])->once();
    }

    // ── Catalog and database ────────────────────────────────────────────

    #[Test]
    public function a_known_setting_without_a_row_is_reported_by_name(): void
    {
        $this->getJson(self::URL)->assertJsonPath('meta.missing', []);

        $this->setting('walk_in_price')->delete();

        $this->getJson(self::URL)->assertJsonPath('meta.missing', ['Single Class Price Without a Package']);
        $this->getJson(self::URL . '?search=logo')->assertJsonPath('meta.missing', ['Single Class Price Without a Package']);
    }
}
