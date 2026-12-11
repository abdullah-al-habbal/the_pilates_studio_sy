<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\Exceptions\FinancialRuleException;
use App\Models\Currency;
use App\Models\ExchangeRateAudit;
use App\Models\User;
use App\Services\Currency\CurrencyService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ExchangeRateService
{
    /** @var array{actor: ?int, ip: ?string}|null */
    public static ?array $auditContext = null;

    public function __construct(private readonly CurrencyService $currencies) {}

    public function isBase(Currency $currency): bool
    {
        return strtoupper($currency->code) === strtoupper((string) config('currency.base_currency'));
    }

    /**
     * Current system rate as the exact DECIMAL(20,8) string. The base currency is always 1.
     */
    public function currentRate(Currency $currency): string
    {
        if ($this->isBase($currency)) {
            return ExactMath::storedRate(1);
        }

        return ExactMath::storedRate($currency->getRawOriginal('exchange_rate') ?? $currency->getAttributes()['exchange_rate']);
    }

    /**
     * Fingerprint of every active rate: a quote taken from it is stale once any rate changes.
     */
    public function ratesToken(): string
    {
        $pairs = $this->currencies->getAllActiveCurrencies()
            ->sortBy('id')
            ->map(fn (Currency $c): string => $c->id . ':' . $this->currentRate($c))
            ->implode('|');

        return hash('sha256', $pairs);
    }

    /**
     * @return Collection<int, array{id: int, code: string, rate: string, decimal_places: int, is_base: bool}>
     */
    public function activeRates(): Collection
    {
        return $this->currencies->getAllActiveCurrencies()->map(fn (Currency $c): array => [
            'id' => $c->id,
            'code' => $c->code,
            'rate' => $this->currentRate($c),
            'decimal_places' => $c->decimal_places,
            'is_base' => $this->isBase($c),
        ])->values();
    }

    /**
     * What every payment form needs: active rates, their fingerprint token and the input limits.
     *
     * @return array{rates_token: string, rate_max_decimals: int, can_override_rates: bool, currencies: list<array<string, mixed>>}
     */
    public function snapshot(bool $canUpdateRates): array
    {
        return [
            'rates_token' => $this->ratesToken(),
            'rate_max_decimals' => (int) config('payments.rate_max_decimals'),
            'can_override_rates' => $canUpdateRates,
            'currencies' => $this->activeRates()->all(),
        ];
    }

    /**
     * Audited, app-wide rate change. Admin and main_admin only (isAdmin covers both).
     * Past ledger lines keep the rate they were recorded with; only new payments use the new rate.
     *
     * $expectedRate (optional) is the rate the caller saw: if another admin changed it in between,
     * the update is refused with RATE_CONFLICT instead of silently overwriting their value.
     *
     * @throws FinancialRuleException
     */
    public function updateRate(
        Currency $currency,
        string|int|float $newRate,
        User $actor,
        string|int|float|null $expectedRate = null,
        ?string $ip = null,
    ): Currency {
        if (! $actor->isAdmin()) {
            throw new FinancialRuleException(FinancialRuleException::RATE_CHANGE_FORBIDDEN, 'You are not allowed to change exchange rates.');
        }

        if ($this->isBase($currency)) {
            throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'The base currency rate is fixed at 1.');
        }

        $normalized = ExactMath::normalizeRate($newRate);
        // The expected rate is compared, not stored: no input decimal limit (a legacy stored rate may have more).
        $expected = $expectedRate === null ? null : ExactMath::storedRate($expectedRate);

        return DB::transaction(function () use ($currency, $normalized, $expected, $actor, $ip): Currency {
            /** @var Currency $locked */
            $locked = Currency::query()->whereKey($currency->getKey())->lockForUpdate()->firstOrFail();
            $current = $this->currentRate($locked);

            if ($expected !== null && $expected !== $current) {
                throw new FinancialRuleException(
                    FinancialRuleException::RATE_CONFLICT,
                    'This rate was changed by someone else a moment ago. Review the current rate and try again.',
                    ['currency_id' => $locked->id, 'current_rate' => $current],
                );
            }

            if ($current === $normalized) {
                return $locked;
            }

            self::$auditContext = ['actor' => $actor->id, 'ip' => $ip];

            try {
                $locked->exchange_rate = $normalized;
                $locked->save();
            } finally {
                self::$auditContext = null;
            }

            return $locked->refresh();
        });
    }

    /**
     * Latest rate changes, newest first, for the quick rate modal.
     *
     * @return Collection<int, array{id: int, currency_id: int, currency_code: ?string, old_rate: ?string, new_rate: string, changed_by: ?string, changed_at: ?string}>
     */
    public function recentChanges(int $limit = 10): Collection
    {
        return ExchangeRateAudit::query()
            ->with(['currency:id,code', 'changedBy:id,fullname'])
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (ExchangeRateAudit $audit): array => [
                'id' => $audit->id,
                'currency_id' => $audit->currency_id,
                'currency_code' => $audit->currency?->code,
                'old_rate' => $audit->getRawOriginal('old_rate') === null ? null : ExactMath::storedRate($audit->getRawOriginal('old_rate')),
                'new_rate' => ExactMath::storedRate($audit->getRawOriginal('new_rate')),
                'changed_by' => $audit->changedBy?->fullname,
                'changed_at' => $audit->changed_at?->toIso8601String(),
            ])
            ->values();
    }
}
