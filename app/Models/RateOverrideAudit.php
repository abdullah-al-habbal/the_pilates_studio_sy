<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['payable_type', 'payable_id', 'currency_id', 'system_rate', 'applied_rate', 'actor_id', 'reason'])]
class RateOverrideAudit extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Rate override audits are append-only.'));
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
