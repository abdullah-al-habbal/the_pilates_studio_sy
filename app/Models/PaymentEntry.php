<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Finance\PaymentDirectionEnum;
use App\Enums\Finance\PaymentRateSourceEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only ledger line. One line per currency per payable.
 * Never updated or deleted: corrections are new entries on a new payable.
 *
 * @property int $id
 * @property PaymentDirectionEnum $direction
 * @property string $payable_type booking | merchandise_order | refund | club_expense
 * @property int $payable_id
 * @property int $currency_id
 * @property string $currency_code
 * @property int $decimal_places
 * @property int $amount Whole currency units
 * @property string|null $rate_applied DECIMAL(20,8) as string, units per 1 base unit
 * @property PaymentRateSourceEnum $rate_source
 * @property bool $is_legacy
 * @property bool $rate_incomplete
 */
#[Fillable([
    'direction', 'payable_type', 'payable_id', 'currency_id', 'currency_code', 'decimal_places',
    'amount', 'rate_applied', 'rate_source', 'rate_override_audit_id', 'is_legacy',
    'rate_incomplete', 'handled_by', 'occurred_at',
])]
class PaymentEntry extends Model
{
    public const TYPE_BOOKING = 'booking';
    public const TYPE_MERCHANDISE_ORDER = 'merchandise_order';
    public const TYPE_REFUND = 'refund';
    public const TYPE_CLUB_EXPENSE = 'club_expense';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'direction' => PaymentDirectionEnum::class,
            'rate_source' => PaymentRateSourceEnum::class,
            'amount' => 'integer',
            'decimal_places' => 'integer',
            'is_legacy' => 'boolean',
            'rate_incomplete' => 'boolean',
            'occurred_at' => 'datetime',
            // rate_applied intentionally has NO cast: it stays the exact DECIMAL string.
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Payment ledger entries are append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('Payment ledger entries are append-only and cannot be deleted.');
        });
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
