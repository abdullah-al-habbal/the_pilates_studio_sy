<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Language;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['en' => true, 'ar' => false] as $code => $isDefault) {
            Language::query()->firstWhere('code', $code) ?? Language::factory()->create(['code' => $code, 'is_active' => true, 'is_default' => $isDefault]);
        }
    }

    public function test_the_choice_is_kept_in_a_cookie_of_its_own(): void
    {
        $this->from('/admin/login')->get('/locale/ar')->assertRedirect('/admin/login')->assertCookie('locale', 'ar');
        $this->get('/locale/xx')->assertCookieMissing('locale');
    }

    public function test_a_slower_request_cannot_bring_the_old_language_back(): void
    {
        // What such a request leaves behind: a session that still says English.
        $this->withCookie('locale', 'ar')->withSession(['locale' => 'en'])->get('/admin/login')->assertOk()->assertSee('lang="ar"', false);
    }

    public function test_a_language_that_is_not_offered_is_ignored(): void
    {
        $this->withCookie('locale', 'xx')->get('/admin/login')->assertOk()->assertSee('lang="en"', false);
    }
}
