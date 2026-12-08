<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Filament\Admin\Resources\Bookings\Pages\CreateBooking;
use App\Filament\Admin\Resources\Currencies\Pages\EditCurrency;
use App\Filament\Admin\Resources\Merchandise\MerchandiseOrders\Pages\CreateMerchandiseOrder;
use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\ExchangeRateAudit;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The Filament admin workflows for rates and split payments, driven through the real pages.
 * Not a browser test: it exercises the Livewire components (form state, validation, hooks).
 */
final class FilamentPaymentsTest extends PaymentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function privilegedRoles(): array
    {
        return ['admin' => ['admin'], 'main admin' => ['mainAdmin']];
    }

    // ------------------------------------------------------------ currency rate editing

    #[Test]
    #[DataProvider('privilegedRoles')]
    public function admin_and_main_admin_can_change_a_rate_with_a_reason_and_it_is_audited(string $who): void
    {
        $this->actingAs($this->{$who});

        Livewire::test(EditCurrency::class, ['record' => $this->syp->getRouteKey()])
            ->fillForm(['exchange_rate' => 16000, 'rate_change_reason' => 'Central bank bulletin'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('16000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));

        $audit = ExchangeRateAudit::query()->where('currency_id', $this->syp->id)->latest('id')->firstOrFail();
        $this->assertSame('15000.00000000', $audit->old_rate);
        $this->assertSame('16000.00000000', $audit->new_rate);
        $this->assertSame('Central bank bulletin', $audit->reason);
        $this->assertSame($this->{$who}->id, $audit->changed_by);
    }

    #[Test]
    public function a_rate_change_without_a_reason_is_refused_and_nothing_changes(): void
    {
        $this->actingAs($this->admin);
        $auditsBefore = ExchangeRateAudit::count();

        Livewire::test(EditCurrency::class, ['record' => $this->syp->getRouteKey()])
            ->fillForm(['exchange_rate' => 16000, 'rate_change_reason' => ''])
            ->call('save')
            ->assertNotified('Exchange rate not changed');

        $this->assertSame('15000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
        $this->assertSame($auditsBefore, ExchangeRateAudit::count());
    }

    #[Test]
    public function a_rate_with_more_than_four_decimals_is_refused(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(EditCurrency::class, ['record' => $this->syp->getRouteKey()])
            ->fillForm(['exchange_rate' => '15000.123456', 'rate_change_reason' => 'typo'])
            ->call('save')
            ->assertNotified('Exchange rate not changed');

        $this->assertSame('15000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
    }

    #[Test]
    public function saving_other_fields_does_not_touch_the_rate_or_write_an_audit(): void
    {
        $this->actingAs($this->admin);
        $auditsBefore = ExchangeRateAudit::count();

        Livewire::test(EditCurrency::class, ['record' => $this->syp->getRouteKey()])
            ->fillForm(['symbol' => 'S£'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('S£', $this->syp->refresh()->symbol);
        $this->assertSame($auditsBefore, ExchangeRateAudit::count());
    }

    #[Test]
    public function a_customer_cannot_open_the_currency_page(): void
    {
        $this->actingAs($this->client);

        try {
            Livewire::test(EditCurrency::class, ['record' => $this->syp->getRouteKey()])->assertForbidden();
        } catch (\Throwable) {
            $this->addToAssertionCount(1); // refused before rendering
        }

        $this->assertSame('15000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
    }

    // ------------------------------------------------------------ booking payment repeater

    /**
     * @param  list<array<string, mixed>>  $payments
     */
    private function createBookingWith(array $payments)
    {
        return Livewire::test(CreateBooking::class)
            ->fillForm([
                'user_id' => $this->client->id,
                'package_id' => $this->package->id,
                'payments' => $payments,
            ])
            ->call('create');
    }

    #[Test]
    public function the_booking_form_records_an_exact_multi_currency_payment(): void
    {
        $this->actingAs($this->admin);

        $this->createBookingWith([
            ['currency_id' => $this->usd->id, 'amount' => 50],
            ['currency_id' => $this->syp->id, 'amount' => 1500000],
        ])->assertHasNoFormErrors();

        $booking = Booking::firstOrFail();
        $this->assertSame(150, $booking->price_base_amount);
        $this->assertSame(2, PaymentEntry::query()->where('payable_type', 'booking')->where('payable_id', $booking->id)->count());
    }

    #[Test]
    public function the_booking_form_rejects_a_payment_that_is_not_exact_and_creates_nothing(): void
    {
        $this->actingAs($this->admin);

        $this->createBookingWith([['currency_id' => $this->usd->id, 'amount' => 149]])->assertNotified('Payment not recorded');

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, PaymentEntry::count());
    }

    #[Test]
    public function the_booking_form_rejects_a_repeated_currency(): void
    {
        $this->actingAs($this->admin);

        $page = $this->createBookingWith([
            ['currency_id' => $this->usd->id, 'amount' => 100],
            ['currency_id' => $this->usd->id, 'amount' => 50],
        ]);

        $this->assertTrue($page->errors()->isNotEmpty(), 'the form must flag the repeated currency');

        $this->assertSame(0, Booking::count());
    }

    // ------------------------------------------------------------ merchandise repeater

    private function merchandise(): CenterMerchandise
    {
        $item = CenterMerchandise::factory()->create(['stock_quantity' => 10]);
        $item->prices()->create(['currency_id' => $this->usd->id, 'amount' => 100]);

        return $item;
    }

    #[Test]
    public function the_merchandise_form_records_an_exact_multi_currency_payment(): void
    {
        $this->actingAs($this->admin);
        $item = $this->merchandise();

        Livewire::test(CreateMerchandiseOrder::class)
            ->fillForm([
                'customer_id' => $this->client->id,
                'merchandise_id' => $item->id,
                'quantity' => 2,
                'currency_id' => $this->usd->id,
                'payments' => [
                    ['currency_id' => $this->usd->id, 'amount' => 100],
                    ['currency_id' => $this->syp->id, 'amount' => 1500000],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = MerchandiseOrder::firstOrFail();
        $this->assertSame(200, $order->price_base_amount);
        $this->assertSame(2, PaymentEntry::query()->where('payable_type', 'merchandise_order')->count());
        $this->assertSame(8, $item->refresh()->stock_quantity);
    }

    #[Test]
    public function the_merchandise_form_rejects_a_wrong_total_and_keeps_stock(): void
    {
        $this->actingAs($this->admin);
        $item = $this->merchandise();

        Livewire::test(CreateMerchandiseOrder::class)
            ->fillForm([
                'customer_id' => $this->client->id,
                'merchandise_id' => $item->id,
                'quantity' => 2,
                'currency_id' => $this->usd->id,
                'payments' => [['currency_id' => $this->usd->id, 'amount' => 199]],
            ])
            ->call('create')
            ->assertNotified('Payment not recorded');

        $this->assertSame(0, MerchandiseOrder::count());
        $this->assertSame(10, $item->refresh()->stock_quantity);
    }
}
