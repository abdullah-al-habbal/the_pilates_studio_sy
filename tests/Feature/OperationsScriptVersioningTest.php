<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Models\Currency;
use App\Models\Language;
use App\Models\User;
use App\Support\Assets\VersionedAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The host caches /js for 7 days: the operations page must load its scripts and ES modules from
 * content-versioned URLs, or browsers keep running an old api.js after a deploy.
 */
final class OperationsScriptVersioningTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_operations_page_loads_versioned_scripts_and_an_import_map(): void
    {
        Language::factory()->create(['code' => 'en', 'is_default' => true, 'is_active' => true]);
        Currency::query()->firstOrCreate(
            ['code' => strtoupper((string) config('currency.base_currency'))],
            ['name' => ['en' => 'US Dollar', 'ar' => 'دولار'], 'symbol' => '$', 'decimal_places' => 2, 'exchange_rate' => 1, 'is_active' => true],
        );
        $admin = User::factory()->create(['role' => UserRoleEnum::ADMIN->value]);

        $html = $this->actingAs($admin)->get('/admin/operations')->assertOk()->getContent();

        $this->assertStringContainsString(e(VersionedAsset::url('js/operations/api.js')), $html);
        $this->assertStringContainsString(e(VersionedAsset::url('js/operations/main.js')), $html);
        $this->assertStringNotContainsString('src="' . asset('js/operations/api.js') . '"', $html);

        $this->assertSame(1, preg_match('#<script type="importmap">(.+?)</script>#s', $html, $m));
        $imports = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['imports'];
        $this->assertSame(VersionedAsset::url('js/operations/modules/rate-modal.js'), $imports[asset('js/operations/modules/rate-modal.js')]);

        // Import map before the first module script, as browsers require.
        $this->assertLessThan(strpos($html, '<script type="module"'), strpos($html, '<script type="importmap">'));
    }

    #[Test]
    public function the_version_follows_the_file_content(): void
    {
        $dir = 'js/__versioning_test';
        $path = $dir . '/x.js';
        @mkdir(public_path($dir));

        try {
            file_put_contents(public_path($path), 'a();');
            $first = VersionedAsset::url($path);
            file_put_contents(public_path($path), 'b();');

            $this->assertNotSame($first, VersionedAsset::url($path));
            $this->assertStringStartsWith(asset($path) . '?v=', $first);
            $this->assertSame(asset($dir . '/missing.js') . '?v=0', VersionedAsset::url($dir . '/missing.js'));
        } finally {
            @unlink(public_path($path));
            @rmdir(public_path($dir));
        }
    }
}
