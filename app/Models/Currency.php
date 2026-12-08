<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExchangeRateService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\Attributes\Translatable;
use Spatie\Translatable\HasTranslations;

#[Fillable(['code', 'name', 'symbol', 'decimal_places', 'exchange_rate', 'is_active'])]
#[Translatable(['name'])]
class Currency extends Model
{
    use HasFactory, HasTranslations;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'decimal_places' => 'integer',
            'exchange_rate' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // Every rate change is audited, whichever path made it. ExchangeRateService supplies the
        // actor/reason; any other path (tinker, seeder) is still recorded as 'unspecified'.
        static::created(function (Currency $currency): void {
            ExchangeRateAudit::create([
                'currency_id' => $currency->id,
                'old_rate' => null,
                'new_rate' => ExactMath::storedRate($currency->getAttributes()['exchange_rate'] ?? 1),
                'changed_by' => ExchangeRateService::$auditContext['actor'] ?? auth()->id(),
                'reason' => ExchangeRateService::$auditContext['reason'] ?? 'initial rate',
                'ip' => null,
                'changed_at' => now(),
            ]);
        });

        static::updated(function (Currency $currency): void {
            if (! $currency->wasChanged('exchange_rate')) {
                return;
            }

            $context = ExchangeRateService::$auditContext;
            $old = $currency->getRawOriginal('exchange_rate');
            $raw = $currency->getAttributes()['exchange_rate'];

            ExchangeRateAudit::create([
                'currency_id' => $currency->id,
                'old_rate' => $old === null ? null : ExactMath::storedRate($old),
                'new_rate' => ExactMath::storedRate($raw),
                'changed_by' => $context['actor'] ?? auth()->id(),
                'reason' => $context['reason'] ?? 'unspecified',
                'ip' => $context['ip'] ?? null,
                'changed_at' => now(),
            ]);
        });
    }

    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public static function findByCode(string $code): ?self
    {
        return static::where('code', strtoupper($code))->where('is_active', true)->first();
    }
}
