<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $class_session_id
 * @property int $user_id
 * @property WaitlistEntryStatusEnum $status
 * @property Carbon $joined_at
 * @property int|null $booking_id
 * @property int|null $booking_session_id
 * @property int|null $accepted_offer_id
 * @property int|null $added_by_admin_id
 * @property int|null $removed_by_admin_id
 * @property Carbon|null $resolved_at
 * @property-read ClassSession $classSession
 * @property-read User $user
 * @property-read WaitlistOffer|null $pendingOffer
 */
#[Fillable([
    'class_session_id',
    'user_id',
    'status',
    'joined_at',
    'booking_id',
    'booking_session_id',
    'accepted_offer_id',
    'added_by_admin_id',
    'removed_by_admin_id',
    'resolved_at',
])]
class WaitlistEntry extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => WaitlistEntryStatusEnum::class,
            'joined_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function isLive(): bool
    {
        return $this->status->isLive();
    }

    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), WaitlistEntryStatusEnum::liveValues());
    }

    #[Scope]
    protected function closed(Builder $query): void
    {
        $query->whereNotIn($query->qualifyColumn('status'), WaitlistEntryStatusEnum::liveValues());
    }

    /** Queue order: first joined, then lowest id. */
    #[Scope]
    protected function inQueueOrder(Builder $query): void
    {
        $query->orderBy('joined_at')->orderBy('id');
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function bookingSession(): BelongsTo
    {
        return $this->belongsTo(BookingSession::class);
    }

    public function addedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_admin_id');
    }

    public function removedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by_admin_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(WaitlistOffer::class, 'entry_id');
    }

    public function pendingOffer(): HasOne
    {
        return $this->hasOne(WaitlistOffer::class, 'entry_id')->whereNotNull('pending_entry_id');
    }
}
