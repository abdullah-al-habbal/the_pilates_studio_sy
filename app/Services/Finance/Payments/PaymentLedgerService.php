<?php

declare(strict_types=1);

namespace App\Services\Finance\Payments;

use App\Enums\Finance\PaymentDirectionEnum;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Models\PaymentEntry;
use App\Models\RateOverrideAudit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Append-only writer/reader for payment_entries. Must be called inside the caller's DB transaction.
 */
final class PaymentLedgerService
{
    /**
     * @param  list<ResolvedLine>  $lines
     */
    public function record(
        PaymentDirectionEnum $direction,
        string $payableType,
        int $payableId,
        array $lines,
        CarbonInterface $occurredAt,
        ?User $handledBy,
    ): void {
        foreach ($lines as $line) {
            $auditId = null;

            if ($line->source === PaymentRateSourceEnum::MANUAL_OVERRIDE) {
                $auditId = RateOverrideAudit::create([
                    'payable_type' => $payableType,
                    'payable_id' => $payableId,
                    'currency_id' => $line->currencyId,
                    'system_rate' => $line->systemRate,
                    'applied_rate' => $line->rate,
                    'actor_id' => $handledBy?->id,
                    'reason' => (string) $line->overrideReason,
                ])->id;
            }

            PaymentEntry::create([
                'direction' => $direction->value,
                'payable_type' => $payableType,
                'payable_id' => $payableId,
                'currency_id' => $line->currencyId,
                'currency_code' => $line->currencyCode,
                'decimal_places' => $line->decimalPlaces,
                'amount' => $line->amount,
                'rate_applied' => $line->rate,
                'rate_source' => $line->source->value,
                'rate_override_audit_id' => $auditId,
                'is_legacy' => false,
                'rate_incomplete' => $line->rate === null,
                'handled_by' => $handledBy?->id,
                'occurred_at' => $occurredAt,
            ]);
        }
    }

    /**
     * @return Collection<int, PaymentEntry>
     */
    public function entries(string $payableType, int $payableId, ?PaymentDirectionEnum $direction = null): Collection
    {
        return PaymentEntry::query()
            ->where('payable_type', $payableType)
            ->where('payable_id', $payableId)
            ->when($direction, fn ($q) => $q->where('direction', $direction->value))
            ->orderBy('id')
            ->get();
    }
}
