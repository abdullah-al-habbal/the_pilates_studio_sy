<?php

declare(strict_types=1);

namespace App\Support\Finance;

use App\Enums\Finance\PaymentDirectionEnum;
use App\Models\Booking;
use App\Models\PaymentEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Read-only presentation of ledger lines for resources. Never exposes override audit internals
 * (reason / actor); those are served by the admin-only rate-audit endpoint.
 */
final class PaymentEntryPresenter
{
    /**
     * @param  iterable<PaymentEntry>  $entries
     *
     * @return list<array<string, mixed>>
     */
    public static function lines(iterable $entries): array
    {
        $out = [];

        foreach ($entries as $e) {
            $out[] = [
                'currency_id' => $e->currency_id,
                'currency_code' => $e->currency_code,
                'decimal_places' => $e->decimal_places,
                'amount' => $e->amount,
                'rate' => $e->rate_applied,
                'rate_source' => $e->rate_source->value,
                'rate_incomplete' => $e->rate_incomplete,
                'direction' => $e->direction->value,
            ];
        }

        return $out;
    }

    /**
     * Incoming (payment) lines of a payable.
     *
     * @return list<array<string, mixed>>
     */
    public static function incomingFor(Model $payable, string $type): array
    {
        /** @var Collection<int, PaymentEntry> $entries */
        $entries = PaymentEntry::query()
            ->where('payable_type', $type)
            ->whereIn('payable_id', $payable instanceof Booking ? $payable->paymentChainIds() : [$payable->getKey()])
            ->where('direction', PaymentDirectionEnum::IN->value)
            ->orderBy('id')
            ->get();

        return self::lines($entries);
    }
}
