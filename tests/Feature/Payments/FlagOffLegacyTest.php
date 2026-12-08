<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Exceptions\FinancialRuleException;
use App\Filament\Admin\Resources\Bookings\Pages\CreateBooking;
use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\ClubExpense;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\Refund;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

/**
 * PAYMENTS_SPLIT_ENABLED=false: every workflow keeps its single-currency behaviour (and still writes
 * one ledger line so reports stay complete); explicit multi-currency input is refused.
 */
final class FlagOffLegacyTest extends PaymentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.split_enabled' => false]);
    }

    private function item(): CenterMerchandise
    {
        $item = CenterMerchandise::factory()->create(['stock_quantity' => 10]);
        $item->prices()->create(['currency_id' => $this->usd->id, 'amount' => 100]);

        return $item;
    }

    #[Test]
    public function a_store_order_with_one_currency_works_and_writes_one_ledger_line(): void
    {
        $item = $this->item();

        $this->actingAs($this->admin)->postJson('/admin/operations/store/orders', [
            'customer_id' => $this->client->id, 'merchandise_id' => $item->id, 'quantity' => 1, 'currency_id' => $this->syp->id,
        ])->assertCreated();

        $order = MerchandiseOrder::firstOrFail();
        $this->assertSame(1500000, $order->paid_amount);
        $this->assertSame(1, PaymentEntry::query()->where('payable_type', 'merchandise_order')->where('payable_id', $order->id)->count());
    }

    #[Test]
    public function store_payment_lines_are_refused(): void
    {
        $item = $this->item();

        $this->actingAs($this->admin)->postJson('/admin/operations/store/orders', [
            'customer_id' => $this->client->id, 'merchandise_id' => $item->id, 'quantity' => 1,
            'payments' => [$this->line($this->usd, 100)],
        ])->assertStatus(422)->assertJsonPath('code', FinancialRuleException::LINES_NOT_ALLOWED);

        $this->assertSame(0, MerchandiseOrder::count());
    }

    #[Test]
    public function a_single_currency_expense_works_and_expense_lines_are_refused(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'currency_id' => $this->usd->id, 'amount' => 40,
        ])->assertCreated();

        $this->assertSame(1, PaymentEntry::query()->where('payable_type', 'club_expense')->count());

        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'payments' => [$this->line($this->usd, 10), $this->line($this->syp, 150000)],
        ])->assertStatus(422)->assertJsonPath('code', FinancialRuleException::LINES_NOT_ALLOWED);

        $this->assertSame(1, ClubExpense::count());
    }

    #[Test]
    public function a_booking_refund_with_a_single_amount_works_and_explicit_lines_are_refused(): void
    {
        $this->actingAs($this->admin)->postJson($this->assignUri(), [
            'user_id' => $this->client->id, 'currency_id' => $this->usd->id,
        ])->assertCreated();
        $booking = Booking::firstOrFail();

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/bookings/{$booking->id}/refund", [
            'target' => ['kind' => 'full_remaining'], 'lines' => [$this->line($this->usd, 150)],
        ])->assertStatus(422)->assertJsonPath('code', FinancialRuleException::LINES_NOT_ALLOWED);
        $this->assertSame(0, Refund::count());

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/bookings/{$booking->id}/refund", ['amount' => 60])->assertOk();
        $this->assertSame(60, Refund::firstOrFail()->amount);
    }

    #[Test]
    public function the_filament_booking_form_keeps_working_without_payment_lines(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(CreateBooking::class)
            ->fillForm(['user_id' => $this->client->id, 'package_id' => $this->package->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Booking::count());
    }
}
