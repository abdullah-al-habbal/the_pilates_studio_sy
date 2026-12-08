<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use PHPUnit\Framework\Attributes\Test;

final class RefundUiVisibilityTest extends PaymentTestCase
{
    #[Test]
    public function only_the_main_admin_is_offered_refund_buttons(): void
    {
        $this->actingAs($this->admin)->get('/admin/operations')
            ->assertOk()->assertSee('window.OperationsCanRefund = false', false);

        $this->actingAs($this->mainAdmin)->get('/admin/operations')
            ->assertOk()->assertSee('window.OperationsCanRefund = true', false);
    }

    #[Test]
    public function the_server_still_refuses_an_admin_who_calls_the_endpoint_directly(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/operations/bookings/1/refund', ['amount' => 1])->assertForbidden();
        $this->actingAs($this->admin)->postJson('/admin/operations/store/orders/1/refund', ['amount' => 1])->assertForbidden();
        $this->actingAs($this->admin)->getJson('/admin/operations/approvals/pending')->assertForbidden();
    }
}
