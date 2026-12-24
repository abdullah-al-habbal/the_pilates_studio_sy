<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CenterMerchandise;
use App\Models\CenterMerchandiseCategory;
use App\Models\Currency;
use App\Models\Package;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Store items (photos, prices, stock) and packages. */
final class OperationsStoreScreensTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->usd = Currency::factory()->create(['code' => 'USD', 'exchange_rate' => 1, 'is_active' => true]);
        $this->actingAs(User::factory()->mainAdmin()->create());
    }

    #[Test]
    public function an_item_keeps_exactly_one_main_photo_and_its_stock_never_goes_down_by_editing(): void
    {
        $category = CenterMerchandiseCategory::query()->create(['name' => ['en' => 'Socks', 'ar' => 'جوارب']]);
        $form = [
            'name' => ['en' => 'Grip socks', 'ar' => 'جوارب مانعة'],
            'category_id' => $category->id,
            'stock_quantity' => 5,
            'prices' => [['currency_id' => $this->usd->id, 'amount' => 10]],
        ];

        $this->post('/admin/operations/records/store-items', $form + ['photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]], ['Accept' => 'application/json'])->assertCreated();

        $item = CenterMerchandise::query()->sole();
        [$first, $second] = $item->images()->orderBy('id')->get();
        $this->assertTrue($first->is_primary);
        $this->assertSame(10, $item->getBasePrice());

        $url = "/admin/operations/records/store-items/{$item->id}";
        $version = fn (): string => $this->getJson($url)->assertOk()->json('data.version');

        $this->postJson($url, ['stock_quantity' => 4, 'version' => $version()] + $form)->assertJsonValidationErrors('stock_quantity');
        $this->postJson($url, $form + ['version' => $version(), 'photos_primary' => $second->id])->assertOk();
        $this->assertTrue($second->refresh()->is_primary);
        $this->assertFalse($first->refresh()->is_primary);

        $this->postJson($url, $form + ['version' => $version(), 'photos_remove' => [$second->id]])->assertOk();
        $this->assertModelMissing($second);
        $this->assertTrue($first->refresh()->is_primary);
        Storage::disk('public')->assertMissing($second->url);
    }

    #[Test]
    public function a_package_is_saved_with_its_prices_and_features(): void
    {
        $this->postJson('/admin/operations/records/packages', [
            'name' => ['en' => 'Ten', 'ar' => 'عشر'],
            'total_credits' => 10,
            'validity_days' => 30,
            'type' => 'standard',
            'is_active' => 1,
            'prices' => [['currency_id' => $this->usd->id, 'amount' => 100]],
            'features' => [['value' => 'Towel included'], ['value' => 'Any class']],
        ])->assertCreated();

        $package = Package::query()->sole();
        $this->assertSame(['Towel included', 'Any class'], $package->features);
        $this->assertSame(100, $package->getBasePrice());

        $this->postJson("/admin/operations/records/packages/{$package->id}/delete")->assertOk();
        $this->assertSoftDeleted($package);
    }
}
