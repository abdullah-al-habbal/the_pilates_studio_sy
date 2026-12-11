<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Waitlist\WaitlistVacancyCloseReasonEnum;
use App\Enums\Waitlist\WaitlistVacancyFilledViaEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $class_session_id
 * @property WaitlistVacancySourceEnum $source
 * @property int|null $freed_by_booking_session_id
 * @property WaitlistVacancyModeEnum $mode
 * @property WaitlistVacancyStatusEnum $status
 * @property WaitlistVacancyCloseReasonEnum|null $close_reason
 * @property WaitlistVacancyFilledViaEnum|null $filled_via
 * @property int|null $filled_entry_id
 * @property int|null $filled_booking_session_id
 * @property int $waiting_count_at_open
 * @property int $required_minutes_at_open
 * @property Carbon|null $urgent_notified_at
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 */
#[Fillable([
    'class_session_id',
    'source',
    'freed_by_booking_session_id',
    'mode',
    'status',
    'close_reason',
    'filled_via',
    'filled_offer_id',
    'filled_entry_id',
    'filled_booking_session_id',
    'waiting_count_at_open',
    'required_minutes_at_open',
    'urgent_notified_at',
    'opened_at',
    'closed_at',
])]
class WaitlistVacancy extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'source' => WaitlistVacancySourceEnum::class,
            'mode' => WaitlistVacancyModeEnum::class,
            'status' => WaitlistVacancyStatusEnum::class,
            'close_reason' => WaitlistVacancyCloseReasonEnum::class,
            'filled_via' => WaitlistVacancyFilledViaEnum::class,
            'waiting_count_at_open' => 'integer',
            'required_minutes_at_open' => 'integer',
            'urgent_notified_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), WaitlistVacancyStatusEnum::OPEN->value);
    }

    public function isUrgent(): bool
    {
        return $this->mode === WaitlistVacancyModeEnum::URGENT;
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class)->withTrashed();
    }

    public function freedByBookingSession(): BelongsTo
    {
        return $this->belongsTo(BookingSession::class, 'freed_by_booking_session_id');
    }

    public function filledEntry(): BelongsTo
    {
        return $this->belongsTo(WaitlistEntry::class, 'filled_entry_id');
    }

    public function filledBookingSession(): BelongsTo
    {
        return $this->belongsTo(BookingSession::class, 'filled_booking_session_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(WaitlistOffer::class, 'vacancy_id');
    }
}
