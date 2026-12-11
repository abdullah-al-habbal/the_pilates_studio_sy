<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Exceptions\FinancialRuleException;
use App\Models\Booking;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;

/**
 * The permission matrix, pinned. Centralising the checks into gates must not change who can do what.
 */
final class FinancialAuthorizationTest extends PaymentTestCase
{
    #[Test]
    public function the_permission_matrix_is_unchanged(): void
    {
        $matrix = [
            //                          main_admin  admin   customer
            'finance.refund' => [true, false, false],
            'finance.approve-expenses' => [true, false, false],
            'finance.view-reports' => [true, false, false],
            'finance.override-rates' => [true, true, false],
            'finance.view-rate-audits' => [true, true, false],
        ];

        foreach ($matrix as $ability => [$main, $admin, $customer]) {
            $this->assertSame($main, Gate::forUser($this->mainAdmin)->allows($ability), "main_admin / {$ability}");
            $this->assertSame($admin, Gate::forUser($this->admin)->allows($ability), "admin / {$ability}");
            $this->assertSame($customer, Gate::forUser($this->client)->allows($ability), "customer / {$ability}");
        }
    }

    #[Test]
    public function guests_are_denied_every_financial_ability(): void
    {
        foreach (['finance.refund', 'finance.approve-expenses', 'finance.view-reports', 'finance.override-rates', 'finance.view-rate-audits'] as $ability) {
            $this->assertFalse(Gate::allows($ability), $ability);
        }
    }

    #[Test]
    public function a_per_line_rate_is_refused_for_everyone_and_a_refund_is_main_admin_only(): void
    {
        $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 750000, ['rate' => '15000'])], $this->admin)
            ->assertStatus(422)
            ->assertJsonPath('code', FinancialRuleException::RATE_CHANGE_FORBIDDEN);

        $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 750000)], $this->admin)
            ->assertCreated();

        $booking = Booking::query()->latest('id')->firstOrFail();
        $this->actingAs($this->admin)->postJson("/admin/operations/bookings/{$booking->id}/refund", [
            'target' => ['kind' => 'full_remaining'],
            'lines' => [$this->line($this->usd, 150)],
        ])->assertForbidden();
    }
}
