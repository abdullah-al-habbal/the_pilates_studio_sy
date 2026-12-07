<?php

declare(strict_types=1);

namespace App\ValueObjects\Landing;

use App\Models\Package;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\PricingService;

class LandingPackageVO
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $credits,
        public readonly ?int $validityDays,
        public readonly int $price,
        public readonly string $currency,
        public readonly array $features,
        public readonly bool $recommended,
    ) {}

    public static function fromModel(Package $package): self
    {
        $pricing = app(PricingService::class);
        $currencyService = app(CurrencyService::class);
        $basePrice = $pricing->getBasePrice($package);
        $currencyCode = $currencyService->getBaseCurrency()->code;

        return new self(
            id: $package->id,
            name: $package->getTranslation('name', app()->getLocale()),
            credits: $package->total_credits,
            // null and 0 both mean "no expiry" (see Booking creation: validity_days > 0 sets expires_at).
            validityDays: $package->validity_days > 0 ? $package->validity_days : null,
            price: (int) $basePrice,
            currency: $currencyCode,
            features: $package->features ?? [],
            recommended: false,
        );
    }
}
