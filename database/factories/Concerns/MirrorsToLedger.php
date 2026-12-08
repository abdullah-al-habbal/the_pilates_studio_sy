<?php

declare(strict_types=1);

namespace Database\Factories\Concerns;

use App\Enums\Finance\PaymentDirectionEnum;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Models\Currency;
use App\Models\PaymentEntry;
use App\Services\Finance\Payments\ExchangeRateService;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Factory rows that carry a payment summary (paid_amount/amount + currency) also get the matching
 * ledger line, exactly like the application code does. Without it, ledger-based reports would not
 * see factory-built money.
 */
trait MirrorsToLedger
{
    protected static function mirrorToLedger(
        string $payableType,
        PaymentDirectionEnum $direction,
        int $payableId,
        ?int $amount,
        ?int $currencyId,
        DateTimeInterface|CarbonInterface|string|null $occurredAt,
        ?int $handledBy = null,
    ): void {
        if ($amount === null || $amount <= 0 || $currencyId === null) {
            return;
        }

        $currency = Currency::find($currencyId);

        if ($currency === null) {
            return;
        }

        PaymentEntry::create([
            'direction' => $direction->value,
            'payable_type' => $payableType,
            'payable_id' => $payableId,
            'currency_id' => $currency->id,
            'currency_code' => $currency->code,
            'decimal_places' => $currency->decimal_places,
            'amount' => $amount,
            'rate_applied' => app(ExchangeRateService::class)->currentRate($currency),
            'rate_source' => PaymentRateSourceEnum::SYSTEM->value,
            'is_legacy' => false,
            'rate_incomplete' => false,
            'handled_by' => $handledBy,
            'occurred_at' => $occurredAt ?? now(),
        ]);
    }
}
