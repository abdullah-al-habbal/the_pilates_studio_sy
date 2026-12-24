<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserStatusEnum;
use App\Models\Testimonial;
use App\Models\User;
use App\ValueObjects\Landing\LandingTestimonialVO;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Testimonials tab of the Operation Panel, and the website section that reads the same rows. */
final class OperationsTestimonialsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/testimonials';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
    }

    /** @param array<string, mixed> $attributes */
    private function make(array $attributes = []): Testimonial
    {
        return Testimonial::query()->create($attributes + [
            'name' => ['en' => 'Lina', 'ar' => 'لينا'],
            'quote' => ['en' => 'Great studio', 'ar' => 'استوديو رائع'],
            'rating' => 5,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function payload(array $changes = []): array
    {
        return $changes + [
            'name' => ['en' => 'Sara', 'ar' => 'سارة'],
            'quote' => ['en' => 'Loved it', 'ar' => 'أحببته'],
            'role' => ['en' => '', 'ar' => ''],
            'rating' => 4,
            'is_active' => 1,
        ];
    }

    private function version(Testimonial $testimonial): string
    {
        return $this->getJson(self::URL . "/{$testimonial->id}")->assertOk()->json('data.version');
    }

    /** @return list<int> */
    private function ids(string $query = ''): array
    {
        return array_column($this->getJson(self::URL . $query)->assertOk()->json('data'), 'id');
    }

    #[Test]
    public function only_an_active_admin_may_use_it(): void
    {
        $row = $this->make();

        foreach ([User::factory()->create(), User::factory()->admin()->create(['status' => UserStatusEnum::DEACTIVATED])] as $user) {
            $this->actingAs($user);
            $this->getJson(self::URL)->assertForbidden();
            $this->post(self::URL, $this->payload(), ['Accept' => 'application/json'])->assertForbidden();
            $this->deleteJson(self::URL . "/{$row->id}")->assertForbidden();
        }

        $this->assertDatabaseCount('testimonials', 1);
    }

    #[Test]
    public function the_server_searches_both_languages_and_filters_by_visibility(): void
    {
        $shown = $this->make(['quote' => ['en' => 'Calm', 'ar' => 'هادئةٌ جداً']]);
        $hidden = $this->make(['name' => ['en' => 'Omar', 'ar' => 'عمر'], 'is_active' => false, 'sort_order' => 2]);

        $this->assertSame([$shown->id], $this->ids('?search=' . urlencode('هادئه')));
        $this->assertSame([$hidden->id], $this->ids('?search=omar'));
        $this->assertSame([$hidden->id], $this->ids('?status=hidden'));
        $this->assertSame([$shown->id], $this->ids('?status=shown'));
    }

    #[Test]
    public function a_new_testimonial_goes_last_and_needs_no_role_or_photo(): void
    {
        $this->make(['sort_order' => 7]);

        $this->post(self::URL, $this->payload(), ['Accept' => 'application/json'])->assertCreated();

        $new = Testimonial::query()->latest('id')->first();
        $this->assertSame(8, $new->sort_order);
        $this->assertNull($new->getRawOriginal('role'));
        $this->assertNull($new->avatar);
        $this->assertSame('سارة', $new->getTranslation('name', 'ar'));
    }

    #[Test]
    public function name_and_quote_are_required_in_both_languages_and_limited(): void
    {
        $this->postJson(self::URL, $this->payload(['name' => ['en' => 'Sara', 'ar' => ''], 'quote' => ['en' => str_repeat('a', 501), 'ar' => 'ن'], 'rating' => 6]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name.ar', 'quote.en', 'rating']);

        $this->assertDatabaseCount('testimonials', 0);
    }

    #[Test]
    public function an_edit_replaces_and_removes_the_photo_file(): void
    {
        $this->post(self::URL, $this->payload(['photo' => UploadedFile::fake()->image('a.jpg')]))->assertCreated();
        $row = Testimonial::query()->sole();
        $first = $row->avatar;
        Storage::disk('public')->assertExists($first);

        $this->post(self::URL . "/{$row->id}", $this->payload(['version' => $this->version($row), 'photo' => UploadedFile::fake()->image('b.png')]))->assertOk();
        $second = $row->refresh()->avatar;
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->post(self::URL . "/{$row->id}", $this->payload(['version' => $this->version($row), 'remove_photo' => 1]))->assertOk();
        $this->assertNull($row->refresh()->avatar);
        Storage::disk('public')->assertMissing($second);
    }

    #[Test]
    public function a_stale_edit_is_refused_but_a_move_is_not_a_change(): void
    {
        $first = $this->make();
        $second = $this->make(['sort_order' => 2]);
        $version = $this->version($second);

        $this->postJson(self::URL . "/{$second->id}/move", ['direction' => 'up'])->assertOk();
        $this->postJson(self::URL . "/{$second->id}", $this->payload(['version' => $version]))->assertOk();

        $this->postJson(self::URL . "/{$second->id}", $this->payload(['version' => $version, 'rating' => 1]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'TESTIMONIAL_CONFLICT')
            ->assertJsonPath('errors.current.rating', 4);
        $this->assertSame(4, $second->refresh()->rating);
        $this->assertSame(2, $first->refresh()->sort_order);
    }

    #[Test]
    public function moving_works_when_order_numbers_are_equal_and_stops_at_the_ends(): void
    {
        $a = $this->make(['sort_order' => 0]);
        $b = $this->make(['sort_order' => 0]);

        $this->postJson(self::URL . "/{$b->id}/move", ['direction' => 'up'])->assertOk();
        $this->assertSame([$b->id, $a->id], $this->ids());

        $this->postJson(self::URL . "/{$b->id}/move", ['direction' => 'up'])->assertOk();
        $this->assertSame([$b->id, $a->id], $this->ids());
    }

    #[Test]
    public function hiding_and_deleting_do_what_they_say(): void
    {
        Storage::disk('public')->put('testimonials/x.webp', 'x');
        $row = $this->make(['avatar' => 'testimonials/x.webp']);

        $this->postJson(self::URL . "/{$row->id}/visibility", ['is_active' => false])->assertOk();
        $this->assertFalse($row->refresh()->is_active);

        $this->deleteJson(self::URL . "/{$row->id}")->assertOk();
        $this->assertDatabaseCount('testimonials', 0);
        Storage::disk('public')->assertMissing('testimonials/x.webp');
        $this->deleteJson(self::URL . "/{$row->id}")->assertNotFound();
    }

    #[Test]
    public function the_website_accepts_a_testimonial_without_role_and_photo(): void
    {
        $value = LandingTestimonialVO::fromModel($this->make()->refresh());

        $this->assertSame('', $value->role);
        $this->assertNull($value->avatar);

        $html = view('landing.partials._testimonials', ['landingData' => (object) [
            'settings' => (object) ['testimonialsTitle' => 'Reviews'],
            'testimonials' => collect([$value]),
        ]])->render();

        $this->assertStringContainsString('Great studio', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    #[Test]
    public function the_list_can_be_sorted_by_date_added(): void
    {
        $older = $this->make(['sort_order' => 2, 'created_at' => now()->subWeek()]);
        $newer = $this->make(['sort_order' => 1]);

        $this->assertSame([$newer->id, $older->id], $this->ids());
        $this->assertSame([$newer->id, $older->id], $this->ids('?sort=newest'));
        $this->assertSame([$older->id, $newer->id], $this->ids('?sort=oldest'));
        $this->assertNotNull($this->getJson(self::URL . "/{$older->id}")->json('data.created_at'));
        $this->getJson(self::URL . '?sort=name')->assertJsonValidationErrors('sort');
    }

    #[Test]
    public function several_can_be_deleted_at_once_with_their_photos(): void
    {
        Storage::disk('public')->put('testimonials/x.webp', 'x');
        $first = $this->make(['avatar' => 'testimonials/x.webp']);
        $second = $this->make(['sort_order' => 2]);
        $kept = $this->make(['sort_order' => 3]);

        $this->postJson(self::URL . '/bulk-delete', ['ids' => []])->assertJsonValidationErrors('ids');
        $this->postJson(self::URL . '/bulk-delete', ['ids' => [$first->id, $second->id, 999999]])
            ->assertOk()->assertJsonPath('data.deleted', 2);

        $this->assertSame([$kept->id], $this->ids());
        Storage::disk('public')->assertMissing('testimonials/x.webp');

        $this->actingAs(User::factory()->create())->postJson(self::URL . '/bulk-delete', ['ids' => [$kept->id]])->assertForbidden();
    }
}
