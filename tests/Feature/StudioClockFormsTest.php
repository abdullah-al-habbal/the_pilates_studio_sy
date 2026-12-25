<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Finance\PaymentOriginEnum;
use App\Events\UserSuccessfullyRegisteredEvent;
use App\Listeners\CreateInitialBookingForUserSuccessfullyRegisteredListener;
use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\Package;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Records\Screens\BookingsScreen;
use App\Records\Screens\StoreOrdersScreen;
use App\Services\Reports\BusinessReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Dates typed and shown in the panel are studio dates; what is stored is UTC. */
final class StudioClockFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Currency $usd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-15 12:00:00');
        $this->usd = Currency::factory()->create(['code' => strtoupper((string) config('currency.base_currency')), 'exchange_rate' => 1, 'decimal_places' => 2]);
        $this->admin = User::factory()->mainAdmin()->create();
        $this->actingAs($this->admin);
    }

    private function revenue(string $month): int
    {
        $reports = app(BusinessReportService::class);

        return (int) $reports->build($reports->range(['period' => 'monthly', 'month' => $month]), [], false)['summary']->sum('totalRevenue');
    }

    private function booking(array $more): Booking
    {
        return Booking::factory()->create($more + [
            'user_id' => User::factory(), 'package_id' => Package::factory(), 'total_credits' => 10, 'remaining_credits' => 5,
            'currency_id' => $this->usd->id, 'paid_amount' => 100,
        ]);
    }

    #[Test]
    public function editing_the_expiry_leaves_a_sale_made_after_midnight_in_its_month(): void
    {
        $booking = $this->booking(['purchased_at' => '2026-02-28 21:30:00', 'expires_at' => '2026-04-01 20:59:59']); // 00:30 on 1 March
        $screen = app(BookingsScreen::class);
        $form = $screen->values($booking);

        $this->assertSame(['purchased_at' => '2026-03-01', 'expires_at' => '2026-04-01'], $form);

        $screen->save($booking, ['expires_at' => '2026-05-01'] + $form, $this->admin);
        $booking->refresh();

        $this->assertSame('2026-02-28 21:30:00', $booking->purchased_at->toDateTimeString());
        $this->assertSame('2026-05-01 20:59:59', $booking->expires_at->toDateTimeString());
        $this->assertSame([0, 100], [$this->revenue('2026-02'), $this->revenue('2026-03')]);

        $screen->save($booking, ['purchased_at' => '2026-02-28'] + $form, $this->admin);
        $this->assertSame([100, 0], [$this->revenue('2026-02'), $this->revenue('2026-03')]);
    }

    #[Test]
    public function a_store_sale_is_recorded_at_the_time_that_was_typed(): void
    {
        $order = MerchandiseOrder::factory()->create([
            'merchandise_id' => CenterMerchandise::factory(), 'customer_id' => User::factory(), 'currency_id' => $this->usd->id, 'paid_amount' => 40, 'ordered_at' => '2026-03-10 10:00:00',
        ]);
        $screen = app(StoreOrdersScreen::class);

        $screen->save($order, ['ordered_at' => '2026-02-28T22:30'] + $screen->values($order), $this->admin);

        $this->assertSame('2026-02-28 19:30:00', $order->fresh()->ordered_at->toDateTimeString());
        $this->assertSame('2026-02-28T22:30', $screen->values($order->fresh())['ordered_at']);
        $this->assertSame([40, 0], [$this->revenue('2026-02'), $this->revenue('2026-03')]);
    }

    #[Test]
    public function a_payment_split_over_currencies_is_shown_with_every_line(): void
    {
        $booking = $this->booking(['paid_amount' => null, 'currency_id' => null]);
        $syp = Currency::query()->where('code', 'SYP')->first() ?? Currency::factory()->create(['code' => 'SYP', 'exchange_rate' => 15500, 'decimal_places' => 0]);

        foreach ([['USD', 2, 40, $this->usd->id], ['SYP', 0, 930000, $syp->id]] as [$code, $decimals, $amount, $currency]) {
            PaymentEntry::create([
                'direction' => 'in', 'payable_type' => PaymentEntry::TYPE_BOOKING, 'payable_id' => $booking->id, 'currency_id' => $currency,
                'currency_code' => $code, 'decimal_places' => $decimals, 'amount' => $amount, 'rate_applied' => '1', 'rate_source' => 'system', 'occurred_at' => now(),
            ]);
        }

        $this->assertContains('40.00 USD + 930,000 SYP', array_column(app(BookingsScreen::class)->card($booking->fresh())['lines'], 1));
    }

    #[Test]
    public function the_sign_up_package_is_free_and_never_a_sale(): void
    {
        Package::factory()->create(['is_active' => true])->prices()->firstOrCreate(['currency_id' => $this->usd->id], ['amount' => 100]);
        $user = User::factory()->create();

        app(CreateInitialBookingForUserSuccessfullyRegisteredListener::class)->handle(new UserSuccessfullyRegisteredEvent($user));

        $gift = $user->bookings()->sole();
        $this->assertSame(PaymentOriginEnum::FREE->value, $gift->getRawOriginal('payment_origin'));
        $this->assertSame([0, 1], [Booking::query()->paid()->count(), Booking::query()->signupGift()->count()]);
        $this->artisan('finance:verify-payments')->assertSuccessful();
    }

    #[Test]
    public function verifying_payments_finds_a_paid_amount_that_reached_no_report(): void
    {
        $booking = $this->booking([]);
        $this->artisan('finance:verify-payments')->assertSuccessful();

        DB::table('payment_entries')->where('payable_id', $booking->id)->delete();

        $this->artisan('finance:verify-payments')->expectsOutputToContain("booking #{$booking->id} says 100 was paid")->assertFailed();
    }
}
