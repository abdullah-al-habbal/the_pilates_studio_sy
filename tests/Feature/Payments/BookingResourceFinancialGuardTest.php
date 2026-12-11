<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Filament\Admin\Resources\Bookings\Pages\CreateBooking;
use App\Filament\Admin\Resources\Bookings\Pages\EditBooking;
use App\Filament\Admin\Resources\Bookings\Pages\ListBookings;
use App\Filament\Admin\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\PaymentEntry;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

/**
 * The Filament booking screens must not be a side door around the payment ledger: no revenue-less
 * bookings, no raw money/credit/status edits, no deletes that erase revenue.
 */
final class BookingResourceFinancialGuardTest extends PaymentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);
    }

    #[Test]
    public function a_booking_created_in_filament_has_a_ledger_line(): void
    {
        Livewire::test(CreateBooking::class)
            ->fillForm([
                'user_id' => $this->client->id,
                'package_id' => $this->package->id,
                'payments' => [['currency_id' => $this->usd->id, 'amount' => 150]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame(1, PaymentEntry::query()->where('payable_type', 'booking')->where('payable_id', $booking->id)->count(), 'a revenue-less booking is invisible to reports');
        $this->assertSame('paid', $booking->payment_origin?->value ?? $booking->payment_origin);
    }

    #[Test]
    public function editing_changes_dates_only_and_ignores_tampered_money_credit_and_status(): void
    {
        $this->assign([$this->line($this->usd, 150)])->assertCreated();
        $booking = Booking::query()->firstOrFail();
        $before = $booking->only(['package_id', 'user_id', 'total_credits', 'remaining_credits', 'paid_amount', 'currency_id', 'status']);

        Livewire::test(EditBooking::class, ['record' => $booking->getKey()])
            ->fillForm(['expires_at' => now()->addDays(90)->format('Y-m-d H:i:s')])
            ->set('data.remaining_credits', 99)
            ->set('data.total_credits', 99)
            ->set('data.paid_amount', 1)
            ->set('data.status', 'cancelled')
            ->call('save');

        $fresh = $booking->fresh();
        $this->assertEquals($before, $fresh->only(array_keys($before)), 'package, price, credits and status are read-only on edit');
        $this->assertSame(now()->addDays(90)->toDateString(), $fresh->expires_at->toDateString());
    }

    #[Test]
    public function no_screen_offers_to_delete_a_booking(): void
    {
        $this->assign([$this->line($this->usd, 150)])->assertCreated();
        $booking = Booking::query()->firstOrFail();

        foreach (['delete', 'forceDelete'] as $action) {
            Livewire::test(EditBooking::class, ['record' => $booking->getKey()])->assertActionDoesNotExist($action);
            Livewire::test(ViewBooking::class, ['record' => $booking->getKey()])->assertActionDoesNotExist($action);
        }

        Livewire::test(ListBookings::class)
            ->assertTableBulkActionDoesNotExist('delete')
            ->assertTableBulkActionDoesNotExist('forceDelete');
    }
}
