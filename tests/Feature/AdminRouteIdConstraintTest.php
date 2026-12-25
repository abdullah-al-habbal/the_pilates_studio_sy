<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A malformed id in an admin URL is a 404, never a 500 from an int-typed action parameter.
 */
final class AdminRouteIdConstraintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        $this->actingAs(User::factory()->admin()->create());
    }

    /** @return array<string, array{string, string}> */
    public static function malformedIdRoutes(): array
    {
        return [
            'session details' => ['get', '/admin/scheduler/sessions/abc'],
            'session capacity' => ['post', '/admin/scheduler/sessions/abc/capacity'],
            'attendance' => ['post', '/admin/scheduler/sessions/1/attendance/abc'],
            'walk-in existing' => ['post', '/admin/scheduler/sessions/abc/walkin/existing'],
            'booking sessions' => ['get', '/admin/operations/bookings/abc/sessions'],
            'booking freeze' => ['post', '/admin/operations/bookings/abc/freeze'],
            'booking refund preview' => ['get', '/admin/operations/bookings/abc/refund-preview'],
            'booking session cancel' => ['post', '/admin/operations/bookings/sessions/abc/cancel'],
            'class show' => ['get', '/admin/operations/classes/abc'],
            'client details' => ['get', '/admin/operations/clients/abc/details'],
            'merchandise refund preview' => ['get', '/admin/operations/store/orders/abc/refund-preview'],
            'package assign' => ['post', '/admin/operations/packages/abc/assign'],
        ];
    }

    #[Test]
    #[DataProvider('malformedIdRoutes')]
    public function malformed_ids_return_404(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertNotFound();
    }

    /** @return array<string, array{string}> */
    public static function recordAddresses(): array
    {
        return collect([
            'bookings/%d/refund-preview', 'bookings/%d/sessions', 'classes/%d', 'classes/%d/view', 'clients/%d/details',
            'records/packages/%d', 'settings/%d', 'settings/%d/history', 'store/orders/%d/refund-preview', 'testimonials/%d',
        ])->mapWithKeys(fn (string $address): array => [$address => ['/admin/operations/' . sprintf($address, 999999)]])->all();
    }

    /** The panel tells "gone" from "failed" by the status: an old link then leads back instead of offering to try again. */
    #[Test]
    #[DataProvider('recordAddresses')]
    public function what_is_not_there_is_404(string $uri): void
    {
        $this->actingAs(User::factory()->mainAdmin()->create());

        $this->getJson($uri)->assertNotFound();
    }
}
