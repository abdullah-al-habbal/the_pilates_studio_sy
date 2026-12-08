<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\Exceptions\FinancialRuleException;
use App\Models\Currency;
use App\Models\User;
use App\Services\Currency\CurrencyService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ExchangeRateService
{
    /** @var array{actor: ?int, reason: ?string, ip: ?string}|null */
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
     * Audited rate change. Admin and main_admin only (isAdmin covers both). The reason is mandatory.
     *
     * @throws FinancialRuleException
     */
    public function updateRate(Currency $currency, string|int|float $newRate, User $actor, ?string $reason, ?string $ip = null): Currency
    {
        if (! $actor->isAdmin()) {
            throw new FinancialRuleException(FinancialRuleException::RATE_CHANGE_FORBIDDEN, 'You are not allowed to change exchange rates.');
        }

        if (blank($reason)) {
            throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'A reason is required to change an exchange rate.');
        }

        if ($this->isBase($currency)) {
            throw new FinancialRuleException(FinancialRuleException::RATE_INVALID, 'The base currency rate is fixed at 1.');
        }

        $normalized = ExactMath::normalizeRate($newRate);

        return DB::transaction(function () use ($currency, $normalized, $actor, $reason, $ip): Currency {
            self::$auditContext = ['actor' => $actor->id, 'reason' => $reason, 'ip' => $ip];

            try {
                $currency->exchange_rate = $normalized;
                $currency->save();
            } finally {
                self::$auditContext = null;
            }

            return $currency->refresh();
        });
    }
}
