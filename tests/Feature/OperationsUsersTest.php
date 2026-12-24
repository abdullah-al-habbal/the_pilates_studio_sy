<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OperationsUsersTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/records/users';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $changes
     *
     * @return array<string, mixed>
     */
    private function form(User $user, array $changes = []): array
    {
        $data = $this->getJson(self::URL . "/{$user->id}")->assertOk()->json('data');

        return $changes + ['version' => $data['version']] + array_map(fn ($value) => $value === false ? 0 : $value, $data['values']);
    }

    #[Test]
    public function an_account_is_added_and_edited_and_an_empty_password_is_kept(): void
    {
        $this->postJson(self::URL, ['fullname' => 'Lina', 'phone_number' => '0990000001', 'password' => 'secret123', 'role' => 'customer', 'status' => 'active', 'allow_notifications' => 0])->assertCreated();
        $user = User::query()->where('phone_number', '0990000001')->sole();
        $this->assertFalse($user->allow_notifications);

        $this->postJson(self::URL . "/{$user->id}", $this->form($user, ['fullname' => 'Lina K', 'password' => '']))->assertOk();

        $user->refresh();
        $this->assertSame('Lina K', $user->fullname);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->postJson(self::URL, ['fullname' => 'Other', 'phone_number' => '0990000001', 'password' => 'secret123', 'role' => 'customer', 'status' => 'active'])
            ->assertJsonValidationErrors('phone_number');
    }

    #[Test]
    public function nobody_is_made_a_main_admin_and_the_main_admin_is_protected(): void
    {
        $main = User::factory()->mainAdmin()->create();
        $client = User::factory()->create();

        $this->postJson(self::URL . "/{$client->id}", $this->form($client, ['role' => 'main_admin']))->assertJsonValidationErrors('role');
        $this->assertSame([], $this->getJson(self::URL . "/{$main->id}")->json('data.fields'));
        $this->postJson(self::URL . "/{$main->id}/delete")->assertStatus(422);
        $this->postJson(self::URL . "/{$this->admin->id}/delete")->assertStatus(422);
        $this->postJson(self::URL . "/{$this->admin->id}", $this->form($this->admin, ['role' => 'customer']))->assertStatus(422);
        $this->assertTrue($this->admin->refresh()->isAdmin());
    }

    #[Test]
    public function an_account_with_bookings_can_be_deleted_and_restored_but_never_erased(): void
    {
        $client = User::factory()->create();
        Booking::factory()->create(['user_id' => $client->id, 'package_id' => Package::factory()->create()->id]);

        $this->postJson(self::URL . "/{$client->id}/delete")->assertOk();
        $this->assertSoftDeleted($client);
        $this->postJson(self::URL . "/{$client->id}/force_delete")->assertStatus(422);
        $this->postJson(self::URL . "/{$client->id}/restore")->assertOk();
        $this->assertNotSoftDeleted($client);
    }

    #[Test]
    public function the_details_show_the_history_of_a_client(): void
    {
        $client = User::factory()->create();
        Booking::factory()->create(['user_id' => $client->id, 'package_id' => Package::factory()->create()->id]);

        $detail = $this->getJson(self::URL . "/{$client->id}")->assertOk()->json('data.detail');

        $this->assertCount(6, $detail['tables']);
        $this->assertCount(1, $detail['tables'][0]['rows']);
    }
}
