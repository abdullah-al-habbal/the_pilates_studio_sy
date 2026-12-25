<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClubExpenseStatusEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\CenterMerchandise;
use App\Models\CenterMerchandiseCategory;
use App\Models\ClassSession;
use App\Models\ClubExpense;
use App\Models\ClubExpenseCategory;
use App\Models\Currency;
use App\Models\Instructor;
use App\Models\MerchandiseOrder;
use App\Models\Package;
use App\Models\Testimonial;
use App\Models\User;
use App\Records\ScreenRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Lists of the panel: the server searches, filters, sorts and pages; the browser gets one page and no more. */
final class OperationsServerListsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::query()->firstOrCreate(
            ['code' => strtoupper((string) config('currency.base_currency'))],
            ['name' => ['en' => 'US Dollar', 'ar' => 'دولار'], 'symbol' => '$', 'decimal_places' => 2, 'exchange_rate' => 1, 'is_active' => true],
        );
        $this->admin = User::factory()->mainAdmin()->create(['fullname' => 'Main Admin', 'email' => 'main@studio.test']);
        $this->actingAs($this->admin);
    }

    /** @return list<int> */
    private function ids(string $url): array
    {
        return array_column($this->getJson(self::URL . $url)->assertOk()->json('data'), 'id');
    }

    private function queries(string $url): int
    {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });
        $this->getJson(self::URL . $url)->assertOk();

        return $count;
    }

    #[Test]
    public function store_items_and_packages_come_one_page_at_a_time_and_are_searched_first(): void
    {
        $socks = CenterMerchandiseCategory::factory()->create(['name' => ['en' => 'Socks', 'ar' => 'جوارب']]);
        CenterMerchandise::factory()->count(23)->create(['name' => ['en' => 'Mat', 'ar' => 'سجادة'], 'category_id' => CenterMerchandiseCategory::factory()->create(['name' => ['en' => 'Gear', 'ar' => 'معدات']])->id]);
        $red = CenterMerchandise::factory()->create(['name' => ['en' => 'Red pair', 'ar' => 'زوج أحمر'], 'category_id' => $socks->id]);

        $first = $this->getJson(self::URL . '/store/items')->assertOk()->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.pagination.total', 24)->assertJsonPath('meta.pagination.total_pages', 2);
        $second = $this->ids('/store/items?page=2');
        $this->assertCount(4, $second);
        $this->assertSame([], array_intersect(array_column($first->json('data'), 'id'), $second));
        $this->assertSame([], $this->ids('/store/items?page=9'));

        // The last page holds it; a search still finds it, by name, by category and by both words.
        foreach (['red', 'socks', 'red socks', 'احمر', 'جوارب'] as $term) {
            $this->assertSame([$red->id], $this->ids('/store/items?search=' . urlencode($term)), $term);
        }
        $this->getJson(self::URL . '/store/items?per_page=500')->assertUnprocessable();

        Package::factory()->count(21)->create(['name' => ['en' => 'Pack', 'ar' => 'باقة'], 'is_active' => true]);
        Package::factory()->create(['name' => ['en' => 'Old', 'ar' => 'قديمة'], 'is_active' => false]);
        $this->getJson(self::URL . '/packages')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.pagination.total', 21);
        $this->assertSame([], $this->ids('/packages?search=old'));
    }

    #[Test]
    public function the_number_of_queries_does_not_grow_with_the_rows(): void
    {
        $lists = ['/clients', '/store/items', '/packages', '/records/store-items', '/records/store-orders', '/records/packages'];
        $grow = function (int $count): void {
            CenterMerchandise::factory()->count($count)->create();
            Package::factory()->count($count)->create(['is_active' => true]);
            User::factory()->count($count)->create()->each(fn (User $user) => MerchandiseOrder::factory()->create(['customer_id' => $user->id]));
        };

        $grow(2);
        $few = array_map($this->queries(...), $lists);
        $grow(12);

        foreach ($lists as $index => $list) {
            $this->assertLessThanOrEqual($few[$index], $this->queries($list), $list);
        }
    }

    #[Test]
    public function clients_are_found_by_name_phone_or_email_and_pages_never_repeat_one(): void
    {
        $same = now()->subDay();
        User::factory()->count(20)->create(['created_at' => $same]);
        $ahmad = User::factory()->create(['fullname' => 'أحمد الهبل', 'phone_number' => '+963911222333', 'email' => 'ahmad@studio.test', 'created_at' => $same]);

        foreach (['احمد', 'الهبل أحمد', '911222', 'ahmad@studio'] as $term) {
            $this->assertSame([$ahmad->id], $this->ids('/clients?search=' . urlencode($term)), $term);
        }
        $this->assertSame([], $this->ids('/clients?search=' . urlencode('%')), 'a percent sign is only a character');

        foreach (['', 'best_user', 'best_seller', 'most_active_booking'] as $filter) {
            $seen = [...$this->ids("/clients?per_page=10&filter={$filter}"), ...$this->ids("/clients?per_page=10&page=2&filter={$filter}"), ...$this->ids("/clients?per_page=10&page=3&filter={$filter}")];
            $this->assertCount(21, $seen, $filter);
            $this->assertCount(21, array_unique($seen), $filter);
        }
    }

    #[Test]
    public function a_clients_attended_and_cancelled_classes_are_counted(): void
    {
        $client = User::factory()->create();
        $booking = Booking::factory()->create(['user_id' => $client->id]);

        // Each seat in a session of its own: one booking cannot sit twice in the same one.
        foreach ([['reserved', 'attended'], ['reserved', 'attended'], ['cancelled', 'missed']] as [$status, $attendance]) {
            BookingSession::factory()->create(['booking_id' => $booking->id, 'class_session_id' => ClassSession::factory()->create(['date' => now()->subWeek()->toDateString()])->id, 'status' => $status, 'attendance_status' => $attendance]);
        }

        $this->getJson(self::URL . '/clients')->assertOk()
            ->assertJsonPath('data.0.sessions_attended', 2)->assertJsonPath('data.0.sessions_cancelled', 1);
    }

    #[Test]
    public function pending_expenses_are_paged_searched_and_kept_for_the_main_admin(): void
    {
        $rent = ClubExpenseCategory::factory()->create(['name' => 'Rent']);
        $water = ClubExpenseCategory::factory()->create(['name' => 'Water']);
        ClubExpense::factory()->count(22)->create(['category_id' => $rent->id, 'status' => ClubExpenseStatusEnum::PENDING]);
        $bill = ClubExpense::factory()->create(['category_id' => $water->id, 'status' => ClubExpenseStatusEnum::PENDING]);
        ClubExpense::factory()->create(['category_id' => $water->id, 'status' => ClubExpenseStatusEnum::APPROVED]);

        $this->getJson(self::URL . '/approvals/pending')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.pagination.total', 23);
        $this->assertSame([$bill->id], $this->ids('/approvals/pending?search=water'));
        $this->assertCount(3, $this->ids('/approvals/pending?page=9'), 'past the end shows the last page');

        $this->assertSame(['Water'], $this->getJson(self::URL . '/finance/categories?search=wat')->assertOk()->json('data'));

        $this->actingAs(User::factory()->admin()->create())->getJson(self::URL . '/approvals/pending')->assertForbidden();
    }

    #[Test]
    public function testimonials_are_searched_filtered_and_sorted_by_the_database(): void
    {
        foreach (range(1, 25) as $i) {
            Testimonial::query()->forceCreate(['name' => ['en' => "Guest {$i}", 'ar' => "ضيفة {$i}"], 'quote' => ['en' => 'Lovely', 'ar' => 'رائع'], 'rating' => 5, 'is_active' => $i % 2 === 0, 'sort_order' => $i, 'created_at' => now()->subMinutes($i)]);
        }

        $page = $this->getJson(self::URL . '/testimonials?status=shown&sort=oldest&search=guest&per_page=10&page=2')->assertOk();
        $page->assertJsonCount(2, 'data')->assertJsonPath('meta.pagination.total', 12)->assertJsonPath('meta.total', 25)->assertJsonPath('meta.shown', 12);
        $this->assertSame([], $this->ids('/testimonials?search=quote'));
        $this->assertCount(20, $this->ids('/testimonials'));
        $this->assertCount(1, $this->ids('/testimonials?search=' . urlencode('ضيفه 17')));
    }

    #[Test]
    public function records_screens_page_by_the_chosen_size_and_combine_everything(): void
    {
        Instructor::query()->insert(array_map(fn (int $i): array => [
            'name' => json_encode(['en' => 'Same name', 'ar' => 'ليلى'], JSON_UNESCAPED_UNICODE), 'title' => json_encode(['en' => 'Coach', 'ar' => 'مدربة'], JSON_UNESCAPED_UNICODE),
            'created_at' => '2026-01-01', 'updated_at' => '2026-01-01',
        ], range(1, 25)));
        Instructor::query()->oldest('id')->first()->delete();
        $url = '/records/instructors?search=' . urlencode('ليلي') . '&filters[deleted]=active&per_page=10';

        foreach (['name', 'updated', 'newest', 'classes'] as $sort) {
            $seen = array_merge(...array_map(fn (int $page): array => $this->ids("{$url}&sort={$sort}&page={$page}"), [1, 2, 3]));
            $this->assertCount(24, $seen, $sort);
            $this->assertCount(24, array_unique($seen), $sort);
        }

        $this->getJson(self::URL . "{$url}")->assertJsonPath('meta.pagination.total', 24)->assertJsonPath('meta.pagination.per_page', 10)->assertJsonPath('meta.pagination.total_pages', 3);
        $this->getJson(self::URL . '/records/instructors?per_page=100000')->assertUnprocessable();
        $this->assertSame([], $this->ids('/records/instructors?search=en'), 'the language key is not a text');
        $this->assertCount(20, $this->ids('/records/instructors?sort=' . urlencode('id;drop table users')), 'an unknown order falls back to the first');
    }

    #[Test]
    public function long_lists_are_offered_a_page_at_a_time_and_only_to_staff(): void
    {
        User::factory()->count(24)->create();
        $rana = User::factory()->create(['fullname' => 'Rana Final', 'phone_number' => '+963900111222']);
        $lookups = 0;

        foreach (app(ScreenRegistry::class)->all() as $key => $screen) {
            foreach (array_keys($screen->lookups()) as $name) {
                $lookups++;
                $this->assertLessThanOrEqual(20, count($this->getJson(self::URL . "/records/{$key}/lookup/{$name}?search=a")->assertOk()->json('data')));
            }
        }
        $this->assertGreaterThan(5, $lookups);

        $url = self::URL . '/records/store-orders/lookup/clients';
        $this->getJson($url)->assertJsonCount(20, 'data')->assertJsonPath('meta.has_more', true);
        $this->getJson("{$url}?page=2")->assertJsonCount(5, 'data')->assertJsonPath('meta.has_more', false);
        $this->getJson("{$url}?search=" . urlencode('900111'))->assertJsonPath('data', [['value' => (string) $rana->id, 'label' => 'Rana Final']]);
        $this->getJson(self::URL . '/records/store-orders/lookup/nothing')->assertNotFound();
        $this->actingAs($rana)->getJson($url)->assertForbidden();
    }

    #[Test]
    public function a_picked_value_is_checked_and_a_filter_names_what_it_holds(): void
    {
        $client = User::factory()->create(['fullname' => 'Dana']);
        $order = MerchandiseOrder::factory()->create(['customer_id' => $client->id]);
        $url = self::URL . "/records/store-orders/{$order->id}";
        $form = $this->getJson($url)->assertOk();
        $this->assertSame(['value' => (string) $client->id, 'label' => 'Dana'], $form->json('data.fields.0.selected'));

        // An admin is not a client and cannot be chosen.
        $this->postJson($url, ['version' => $form->json('data.version'), 'customer_id' => $this->admin->id, 'ordered_at' => '2026-01-01T10:00'])
            ->assertJsonValidationErrors(['customer_id' => __('dashboard.operations_ui.records.errors.choose')]);
        // Deleted since, but already on the order: stays valid.
        $client->delete();
        $this->postJson($url, ['version' => $this->getJson($url)->json('data.version'), 'customer_id' => $client->id, 'ordered_at' => '2026-01-01T10:00'])->assertOk();

        $seat = BookingSession::factory()->create();
        $filters = collect($this->getJson(self::URL . "/records/booking-sessions?filters[booking]={$seat->booking_id}")->assertOk()->assertJsonCount(1, 'data')->json('meta.filters'))->keyBy('key');
        $this->assertSame((string) $seat->booking_id, $filters['booking']['selected']['value']);
        $this->assertSame([], $this->ids('/records/booking-sessions?filters[booking]=999999'));
    }
}
