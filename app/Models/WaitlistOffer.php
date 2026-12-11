<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Waitlist\WaitlistOfferStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $vacancy_id
 * @property int $entry_id
 * @property WaitlistOfferStatusEnum $status
 * @property Carbon $offered_at
 * @property Carbon $expires_at
 * @property Carbon|null $responded_at
 * @property Carbon|null $push_sent_at
 */
#[Fillable([
    'vacancy_id',
    'entry_id',
    'status',
    'offered_at',
    'expires_at',
    'responded_at',
    'push_sent_at',
])]
class WaitlistOffer extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => WaitlistOfferStatusEnum::class,
            'offered_at' => 'datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'push_sent_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === WaitlistOfferStatusEnum::PENDING;
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(WaitlistVacancy::class, 'vacancy_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(WaitlistEntry::class, 'entry_id');
    }
}
