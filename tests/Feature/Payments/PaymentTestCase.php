<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\UserRoleEnum;
use App\Models\Currency;
use App\Models\Language;
use App\Models\Package;
use App\Models\User;
use App\Services\Finance\Payments\ExchangeRateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Shared fixture: USD base (rate 1), SYP rate 15000, EUR rate 0.9 (sub-1), a 150 USD package.
 */
abstract class PaymentTestCase extends TestCase
{
    use RefreshDatabase;

    protected Currency $usd;

    protected Currency $syp;

    protected Currency $eur;

    protected User $admin;

    protected User $mainAdmin;

    protected User $client;

    protected Package $package;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.split_enabled' => true]);

        Language::factory()->create(['code' => 'en', 'is_default' => true, 'is_active' => true]);

        $this->usd = Currency::query()->firstOrCreate(
            ['code' => strtoupper((string) config('currency.base_currency'))],
            ['name' => ['en' => 'US Dollar', 'ar' => 'دولار'], 'symbol' => '$', 'decimal_places' => 2, 'exchange_rate' => 1, 'is_active' => true],
        );
        $this->syp = Currency::factory()->create(['code' => 'SYP', 'decimal_places' => 0, 'exchange_rate' => 15000]);
        $this->eur = Currency::factory()->create(['code' => 'EUR', 'decimal_places' => 2, 'exchange_rate' => 0.9]);

        $this->admin = User::factory()->create(['role' => UserRoleEnum::ADMIN->value]);
        $this->mainAdmin = User::factory()->create(['role' => UserRoleEnum::MAIN_ADMIN->value]);
        $this->client = User::factory()->create();

        $this->package = $this->packageWithBasePrice(150, 8);
    }

    protected function packageWithBasePrice(int $price, int $credits = 8): Package
    {
        $package = Package::factory()->create(['total_credits' => $credits]);
        $package->prices()->updateOrCreate(['currency_id' => $this->usd->id], ['amount' => $price]);

        return $package;
    }

    protected function token(): string
    {
        return app(ExchangeRateService::class)->ratesToken();
    }

    protected function assignUri(?Package $package = null): string
    {
        return '/admin/operations/packages/' . ($package ?? $this->package)->id . '/assign';
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     */
    protected function assign(array $payments, ?User $as = null, array $extra = [], ?Package $package = null, ?User $for = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->postJson($this->assignUri($package), [
            'user_id' => ($for ?? $this->client)->id,
            'payments' => $payments,
            ...$extra,
        ]);
    }

    protected function line(Currency $currency, int $amount, array $extra = []): array
    {
        return ['currency_id' => $currency->id, 'amount' => $amount, ...$extra];
    }
}
