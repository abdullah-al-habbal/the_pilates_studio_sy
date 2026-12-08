<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Booking;
use App\Models\ClubExpense;
use App\Models\Refund;
use App\Repositories\Eloquent\Refund\RefundEloquentRepository;
use App\Services\Booking\BookingEditService;
use App\Services\Booking\PendingPurchaseService;
use App\Support\Time\StudioTime;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

final class ExpenseApprovalAndScopeTest extends PaymentTestCase
{
    private function pendingExpense(): ClubExpense
    {
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'payments' => [$this->line($this->usd, 10)],
        ])->assertCreated();

        return ClubExpense::query()->latest('id')->firstOrFail();
    }

    #[Test]
    public function an_expense_can_be_decided_only_once(): void
    {
        $expense = $this->pendingExpense();
        $this->assertSame('pending', $expense->status->value);

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/approvals/{$expense->id}/approve")->assertOk();
        $approvedAt = $expense->fresh()->approved_at;

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/approvals/{$expense->id}/approve")->assertStatus(422);
        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/approvals/{$expense->id}/reject", ['rejection_reason' => 'late'])->assertStatus(422);

        $fresh = $expense->fresh();
        $this->assertSame('approved', $fresh->status->value, 'an approved expense must not flip to rejected');
        $this->assertEquals($approvedAt, $fresh->approved_at);
        $this->assertNull($fresh->rejected_by);
    }

    #[Test]
    public function a_rejected_expense_cannot_be_approved_later(): void
    {
        $expense = $this->pendingExpense();

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/approvals/{$expense->id}/reject", ['rejection_reason' => 'no'])->assertOk();
        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/approvals/{$expense->id}/approve")->assertStatus(422);

        $this->assertSame('rejected', $expense->fresh()->status->value);
        $this->assertNull($expense->fresh()->approved_by);
    }

    #[Test]
    public function refund_totals_can_be_scoped_to_the_admin_who_issued_them(): void
    {
        // Fully explicit rows: the factories' random relations collide on unique keys. The Refund
        // factory mirrors each refund into the ledger itself (OUT line, `amount`).
        $booking = Booking::factory()->create([
            'user_id' => $this->client->id, 'package_id' => $this->package->id, 'currency_id' => $this->usd->id,
            'status' => 'cancelled',
        ]);

        foreach ([[$this->admin, 100], [$this->mainAdmin, 400]] as [$by, $amount]) {
            Refund::factory()->create([
                'refundable_type' => 'bookings', 'refundable_id' => $booking->id, 'user_id' => $this->client->id,
                'currency_id' => $this->usd->id, 'amount' => $amount, 'refunded_by' => $by->id,
            ]);
        }

        $repo = app(RefundEloquentRepository::class);

        $this->assertSame(500, (int) $repo->getTotalsByCurrency()->get($this->usd->id)->total);
        $this->assertSame(100, (int) $repo->getTotalsByCurrency(null, null, $this->admin->id)->get($this->usd->id)->total, 'a scoped admin must not see other admins refunds');
    }

    #[Test]
    public function the_breakdown_counts_approved_expenses_only_and_never_adds_currencies(): void
    {
        $this->actingAs($this->mainAdmin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'payments' => [$this->line($this->usd, 10), $this->line($this->syp, 150000)],
        ])->assertCreated(); // main admin: approved at once
        $this->pendingExpense(); // admin: stays pending

        $rows = $this->actingAs($this->mainAdmin)
            ->getJson('/admin/operations/finance/expenses/breakdown?date=' . now(StudioTime::timezone())->toDateString())
            ->assertOk()->json('data');

        $this->assertCount(1, $rows, 'the pending expense must not appear');
        $this->assertArrayNotHasKey('total_amount', $rows[0], 'a cross-currency sum is meaningless');
        $this->assertEqualsCanonicalizing([10, 150000], array_column($rows[0]['by_currency'], 'amount'));
    }

    #[Test]
    public function an_expense_without_a_date_is_dated_in_the_studio_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 22:30:00', 'UTC')); // already 2026-12-09 in Damascus

        $this->pendingExpense();

        $this->assertSame('2026-12-09', ClubExpense::query()->latest('id')->firstOrFail()->expense_date->toDateString());
    }

    #[Test]
    public function a_pending_purchase_shows_a_readable_status_and_cannot_be_edited(): void
    {
        $booking = app(PendingPurchaseService::class)->request($this->client, $this->package);

        $row = $this->actingAs($this->admin)->getJson("/admin/operations/clients/{$this->client->id}/details")
            ->assertOk()->json('data.packages.0');

        $this->assertSame('pending_payment', $row['status']);
        $this->assertSame('Pending payment', $row['status_label']);
        $this->assertFalse($row['can_edit']);

        $this->expectException(ValidationException::class);
        app(BookingEditService::class)->updateDates($booking->id, now()->subDay(), now()->addMonth(), $this->admin->id);
    }
}
