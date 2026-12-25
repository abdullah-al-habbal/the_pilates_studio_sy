<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Waitlist\WaitlistFixtures;
use Tests\TestCase;

/**
 * Backend bounds that mirror the schedule and operations form limits.
 */
final class AdminRequestBoundsTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        $this->actingAs(User::factory()->admin()->create());
    }

    #[Test]
    public function capacity_above_the_maximum_is_rejected(): void
    {
        $session = $this->classSessionAt(8);

        $this->postJson("/admin/operations/schedule/{$session->id}/capacity", ['capacity' => 501, 'reason' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('capacity');
    }

    #[Test]
    public function capacity_below_one_is_rejected(): void
    {
        $session = $this->classSessionAt(8);

        $this->postJson("/admin/operations/schedule/{$session->id}/capacity", ['capacity' => 0, 'reason' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('capacity');
    }

    #[Test]
    public function waitlist_replace_entry_id_must_be_positive(): void
    {
        $session = $this->classSessionAt(8);

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist", ['user_id' => $this->client()->id, 'replace_entry_id' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors('replace_entry_id');
    }

    #[Test]
    public function push_notification_recipients_must_be_unique_and_bounded(): void
    {
        $client = $this->client();

        $this->postJson('/admin/operations/notifications/send', [
            'title' => 'Hi', 'body' => 'Body', 'target' => 'specific', 'user_ids' => [$client->id, $client->id],
        ])->assertStatus(422)->assertJsonValidationErrors('user_ids.1');
    }

    #[Test]
    public function expense_payment_lines_need_an_existing_currency(): void
    {
        $this->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'payments' => [['currency_id' => 999999, 'amount' => 5]],
        ])->assertStatus(422)->assertJsonValidationErrors('payments.0.currency_id');
    }
}
