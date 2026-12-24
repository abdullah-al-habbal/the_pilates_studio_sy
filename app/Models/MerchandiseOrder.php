<?php

// app\Models\MerchandiseOrder.php
declare(strict_types=1);

namespace App\Models;

use App\Observers\MerchandiseOrderObserver;
use App\Services\Currency\PricingService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read float|null $exchange_rate_snapshot Immutable rate at transaction time for audit accuracy
 */
#[Fillable([
    'merchandise_id',
    'quantity',
    'customer_id',
    'created_by',
    'ordered_at',
    'currency_id',
    'paid_amount',
    'exchange_rate_snapshot',
    'merchandise_name_snapshot',
    'merchandise_unit_price_snapshot',
])]
#[ObservedBy([MerchandiseOrderObserver::class])]
class MerchandiseOrder extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'ordered_at' => 'datetime',
            'paid_amount' => 'integer',
            'exchange_rate_snapshot' => 'float',
            'merchandise_name_snapshot' => 'array',
            'merchandise_unit_price_snapshot' => 'integer',
        ];
    }

    protected function totalPrice(): Attribute
    {
        return Attribute::make(
            get: function (): int {
                if ($this->paid_amount !== null) {
                    return $this->paid_amount;
                }

                if ($this->merchandise_unit_price_snapshot !== null) {
                    return $this->merchandise_unit_price_snapshot * $this->quantity;
                }

                if ($this->merchandise) {
                    $pricing = app(PricingService::class);
                    $basePrice = $pricing->getBasePrice($this->merchandise);
                    if ($basePrice !== null && $this->currency_id) {
                        return $pricing->calculateAmount($basePrice * $this->quantity, $this->currency_id);
                    }
                }

                return 0;
            },
        );
    }

    public function merchandise(): BelongsTo
    {
        return $this->belongsTo(CenterMerchandise::class, 'merchandise_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function paymentEntries(): HasMany
    {
        return $this->hasMany(PaymentEntry::class, 'payable_id')->where('payable_type', PaymentEntry::TYPE_MERCHANDISE_ORDER);
    }
}
