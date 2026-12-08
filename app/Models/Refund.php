<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property-read float|null $exchange_rate_snapshot Immutable rate at transaction time for audit accuracy
 */
#[Fillable([
    'refundable_type',
    'refundable_id',
    'user_id',
    'currency_id',
    'amount',
    'reason',
    'refunded_by',
    'refunded_at',
    'exchange_rate_snapshot',
])]
class Refund extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'refunded_at' => 'datetime',
            'exchange_rate_snapshot' => 'float',
            'target_base_amount' => 'integer',
            'suggested_base_amount' => 'integer',
            'suggestion_context' => 'array',
        ];
    }

    public function refundable(): MorphTo
    {
        return $this->morphTo();
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function isBookingRefund(): bool
    {
        return in_array($this->refundable_type, [Booking::class, (new Booking)->getTable()], true);
    }

    public function isStoreRefund(): bool
    {
        return in_array($this->refundable_type, [MerchandiseOrder::class, (new MerchandiseOrder)->getTable()], true);
    }

    protected function refundableTitle(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match (true) {
                $this->isBookingRefund() => "Booking #{$this->refundable_id}",
                $this->isStoreRefund() => "Order #{$this->refundable_id}",
                default => "Unknown #{$this->refundable_id}",
            },
        );
    }

    public function paymentEntries(): HasMany
    {
        return $this->hasMany(PaymentEntry::class, 'payable_id')->where('payable_type', PaymentEntry::TYPE_REFUND);
    }
}
