<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Package;
use App\ValueObjects\Landing\LandingPackageVO;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * validity_days is nullable: null and 0 both mean "no expiry". The landing VO used to
 * declare a non-nullable int and threw a TypeError for such packages.
 */
final class LandingPackageVOTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: int|null, 1: int|null}> */
    public static function validityProvider(): array
    {
        return [
            'null means no expiry' => [null, null],
            'zero means no expiry' => [0, null],
            '30 days is kept' => [30, 30],
        ];
    }

    #[Test]
    #[DataProvider('validityProvider')]
    public function it_maps_validity_days(?int $stored, ?int $expected): void
    {
        $package = Package::factory()->create(['validity_days' => $stored]);

        $vo = LandingPackageVO::fromModel($package->fresh());

        $this->assertSame($expected, $vo->validityDays);
    }
}
