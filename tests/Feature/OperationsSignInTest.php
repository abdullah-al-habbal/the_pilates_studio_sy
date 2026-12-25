<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Enums\UserStatusEnum;
use App\Models\Currency;
use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Staff sign-in, sign-out, their own account page and the way between the two panels. */
final class OperationsSignInTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN = '/admin/login';

    private const PROFILE = '/admin/profile';

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['code' => 'en', 'is_default' => true, 'is_active' => true]);
        Currency::query()->firstOrCreate(
            ['code' => strtoupper((string) config('currency.base_currency'))],
            ['name' => ['en' => 'US Dollar', 'ar' => 'دولار'], 'symbol' => '$', 'decimal_places' => 2, 'exchange_rate' => 1, 'is_active' => true],
        );
    }

    /** @param array<string, mixed> $attributes */
    private function admin(array $attributes = []): User
    {
        return User::factory()->admin()->create(['email' => 'staff@example.test', 'password' => 'secret-1', ...$attributes]);
    }

    /** @param array<string, mixed> $input */
    private function signIn(array $input = []): TestResponse
    {
        return $this->from(self::LOGIN)->post(self::LOGIN, ['email' => 'staff@example.test', 'password' => 'secret-1', ...$input]);
    }

    #[Test]
    public function a_visitor_signs_in_and_lands_on_the_page_they_asked_for(): void
    {
        $admin = $this->admin();

        $this->get('/admin')->assertRedirect('/admin/operations');
        $this->get('/admin/scheduler')->assertRedirect(self::LOGIN);
        $this->get(self::LOGIN)->assertOk()->assertSee('autocomplete="current-password"', false);

        $before = session()->getId();
        $this->signIn()->assertRedirect('/admin/scheduler');
        $this->assertAuthenticatedAs($admin);
        $this->assertNotSame($before, session()->getId());

        $this->get(self::LOGIN)->assertRedirect('/admin/operations');
    }

    #[Test]
    public function without_a_page_in_mind_sign_in_opens_the_panel_and_remembers_only_when_asked(): void
    {
        $this->admin();
        $cookie = auth()->guard('web')->getRecallerName();

        $this->signIn()->assertRedirect('/admin/operations')->assertCookieMissing($cookie);
        $this->post('/admin/logout');
        $this->signIn(['remember' => '1'])->assertCookie($cookie);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function refused(): array
    {
        return [
            'wrong password' => [[], ['password' => 'nope']],
            'unknown email' => [[], ['email' => 'nobody@example.test']],
            'client' => [['role' => UserRoleEnum::CUSTOMER], []],
            'deactivated admin' => [['status' => UserStatusEnum::DEACTIVATED], []],
            'frozen admin' => [['status' => UserStatusEnum::FROZEN], []],
            'deleted admin' => [['deleted_at' => '2026-01-01 00:00:00'], []],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $input
     */
    #[Test]
    #[DataProvider('refused')]
    public function everyone_else_gets_the_same_answer(array $attributes, array $input): void
    {
        $this->admin($attributes);

        $this->signIn($input)->assertRedirect(self::LOGIN)->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest();
    }

    #[Test]
    public function the_sixth_try_in_a_minute_waits_even_with_the_right_password(): void
    {
        $this->admin();

        foreach (range(1, 5) as $try) {
            $this->signIn(['password' => 'nope'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $this->signIn();
        $this->assertStringContainsString('Too many', session('errors')->first('email'));
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->signIn();
        $this->assertAuthenticated();
    }

    #[Test]
    public function one_address_cannot_try_many_accounts(): void
    {
        $this->admin();

        foreach (range(1, 20) as $number) {
            $this->signIn(['email' => "guess{$number}@example.test"]);
        }

        $this->signIn();
        $this->assertGuest();
    }

    #[Test]
    public function signing_out_ends_the_session_and_keeps_the_language(): void
    {
        Language::factory()->create(['code' => 'ar', 'is_default' => false, 'is_active' => true]);

        $this->actingAs($this->admin())->withSession(['locale' => 'ar', 'other' => 1])->post('/admin/logout')->assertRedirect(self::LOGIN);

        $this->assertGuest();
        $this->assertFalse(session()->has('other'));
        $this->get(self::LOGIN)->assertSee('تسجيل الدخول')->assertSee('dir="rtl"', false);
        $this->get('/admin/operations')->assertRedirect(self::LOGIN);
    }

    #[Test]
    public function someone_signed_in_without_access_can_use_another_account(): void
    {
        $this->actingAs($this->admin(['status' => UserStatusEnum::DEACTIVATED]))->get(self::LOGIN)->assertOk()->assertSee('name="password"', false);
        $this->get(self::PROFILE)->assertForbidden();

        $other = User::factory()->admin()->create(['email' => 'other@example.test', 'password' => 'secret-2']);
        $this->signIn(['email' => 'other@example.test', 'password' => 'secret-2']);
        $this->app['auth']->forgetGuards();
        $this->get('/admin/operations')->assertOk();
        $this->assertAuthenticatedAs($other);

        $this->post('/admin/logout')->assertRedirect(self::LOGIN);
        $this->assertGuest();
    }

    #[Test]
    public function the_two_panels_link_to_each_other(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/operations')->assertOk()
            ->assertSee('data-tab="schedule"', false)
            ->assertSee('href="' . route('admin.operations.index') . '#schedule"', false)
            ->assertSee(route('admin.profile'), false)
            ->assertSee(route('admin.logout'), false);
        $this->get('/admin/scheduler')->assertOk()->assertSee('href="' . route('admin.operations.index') . '"', false);
    }

    #[Test]
    public function a_name_is_changed_without_the_password_but_the_email_is_not(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->from(self::PROFILE);

        $this->put(self::PROFILE, ['fullname' => 'New Name', 'email' => $admin->email])->assertRedirect(self::PROFILE)->assertSessionHasNoErrors();
        $this->assertSame('New Name', $admin->refresh()->fullname);

        $this->put(self::PROFILE, ['fullname' => 'New Name', 'email' => 'other@example.test'])->assertSessionHasErrors('current_password');
        $this->put(self::PROFILE, ['fullname' => 'New Name', 'email' => 'other@example.test', 'current_password' => 'nope'])->assertSessionHasErrors('current_password');
        $this->assertSame('staff@example.test', $admin->refresh()->email);

        $this->put(self::PROFILE, ['fullname' => 'New Name', 'email' => 'other@example.test', 'current_password' => 'secret-1'])->assertSessionHasNoErrors();
        $this->assertSame('other@example.test', $admin->refresh()->email);
    }

    #[Test]
    public function an_email_in_use_is_refused(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($this->admin())->put(self::PROFILE, ['fullname' => 'A', 'email' => 'taken@example.test', 'current_password' => 'secret-1'])
            ->assertSessionHasErrors('email');
    }

    #[Test]
    public function a_new_password_keeps_this_session_and_ends_the_others(): void
    {
        Http::fake(); // the check against leaked passwords
        $admin = $this->admin();
        $this->signIn();
        $this->get(self::PROFILE)->assertOk();
        $before = session('password_hash_web');
        $this->assertNotNull($before);

        $input = ['fullname' => 'A', 'email' => $admin->email, 'password' => 'Better-Secret-2', 'current_password' => 'secret-1'];
        $this->put(self::PROFILE, [...$input, 'password_confirmation' => 'typo'])->assertSessionHasErrors('password');
        $this->put(self::PROFILE, [...$input, 'password_confirmation' => 'Better-Secret-2'])->assertSessionHasNoErrors();
        $this->get('/admin/operations')->assertOk();

        // Another browser still carries the old password's mark.
        $this->withSession(['password_hash_web' => $before])->getJson('/admin/operations/packages')->assertUnauthorized();
        $this->assertGuest();

        $this->signIn(['password' => 'Better-Secret-2'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    #[Test]
    public function changing_your_own_password_under_users_does_not_sign_you_out(): void
    {
        $admin = $this->admin();
        $this->signIn();
        $url = "/admin/operations/records/users/{$admin->id}";
        $version = $this->getJson($url)->assertOk()->json('data.version');

        $this->postJson($url, [
            'version' => $version, 'fullname' => 'A', 'phone_number' => $admin->phone_number, 'email' => $admin->email, 'password' => 'another-1',
            'role' => $admin->role->value, 'status' => $admin->status->value, 'allow_notifications' => '1',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/admin/operations/packages')->assertOk();
    }
}
