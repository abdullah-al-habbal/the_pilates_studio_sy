<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceStatusEnum;
use App\Enums\BookingSessionStatusEnum;
use App\Policies\BookingSessionPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'booking_id',
    'class_session_id',
    'status',
    'cancelled_at',
    'cancellation_reason',
    'cancelled_by_user_id',
    'cancelled_by_admin_id',
    'attendance_status',
    'attended_at',
    'attendance_updated_by',
    'cancellation_type',
])]
#[UsePolicy(BookingSessionPolicy::class)]
class BookingSession extends Model
{
    use HasFactory;

    /** `cancellation_type` of a seat that stays reserved because the client cancelled too late: the credit is spent. */
    public const LATE_CANCELLATION = 3;

    protected function casts(): array
    {
        return [
            'cancelled_at' => 'datetime',
            'attended_at' => 'datetime',
            'status' => BookingSessionStatusEnum::class,
            'attendance_status' => AttendanceStatusEnum::class,
        ];
    }

    /** Reserved seats of classes that have ended on the studio clock: the only ones that can be attended or missed. */
    #[Scope]
    protected function inEndedClass(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), BookingSessionStatusEnum::RESERVED)
            ->whereHas('classSession', fn (Builder $session) => $session->ended());
    }

    /** People who came. */
    #[Scope]
    protected function attended(Builder $query): void
    {
        $query->inEndedClass()->where($query->qualifyColumn('attendance_status'), AttendanceStatusEnum::ATTENDED);
    }

    /** People somebody marked as absent. Late cancellations are not among them. */
    #[Scope]
    protected function markedMissed(Builder $query): void
    {
        $query->inEndedClass()
            ->where($query->qualifyColumn('attendance_status'), AttendanceStatusEnum::MISSED)
            ->whereNotNull($query->qualifyColumn('attendance_updated_by'))
            ->where(fn (Builder $query) => $query
                ->whereNull($query->qualifyColumn('cancellation_type'))
                ->orWhere($query->qualifyColumn('cancellation_type'), '!=', self::LATE_CANCELLATION));
    }

    /** Seats nobody has recorded anything for: `missed` is also the column default. */
    #[Scope]
    protected function unmarked(Builder $query): void
    {
        $query->inEndedClass()
            ->where($query->qualifyColumn('attendance_status'), AttendanceStatusEnum::MISSED)
            ->whereNull($query->qualifyColumn('attendance_updated_by'));
    }

    /** Whether somebody recorded the attendance, rather than the row still holding its default. */
    public function hasRecordedAttendance(): bool
    {
        return $this->isAttended() || $this->attendance_updated_by !== null;
    }

    public function isCancelled(): bool
    {
        return $this->status === BookingSessionStatusEnum::CANCELLED;
    }

    public function isReserved(): bool
    {
        return $this->status === BookingSessionStatusEnum::RESERVED;
    }

    public function isAttended(): bool
    {
        return $this->attendance_status === AttendanceStatusEnum::ATTENDED;
    }

    public function isMissed(): bool
    {
        // A cancelled reservation keeps the column default ("missed"), so it must never count as missed.
        return $this->isReserved() && $this->attendance_status === AttendanceStatusEnum::MISSED;
    }

    public function markAttended(): void
    {
        $this->update([
            'attendance_status' => AttendanceStatusEnum::ATTENDED,
            'attended_at' => now(),
        ]);
    }

    public function markMissed(): void
    {
        $this->update([
            'attendance_status' => AttendanceStatusEnum::MISSED,
            'attended_at' => null,
        ]);
    }

    protected function canCancel(): Attribute
    {
        return Attribute::make(
            get: function () {
                try {
                    if (! $this->isReserved() || ! $this->classSession) {
                        return false;
                    }

                    return ! $this->classSession->is_within_cancellation_window
                        && ! $this->classSession->is_past;
                } catch (\Exception) {
                    return false;
                }
            },
        );
    }

    protected function canMarkAttended(): Attribute
    {
        return Attribute::make(
            get: function () {
                try {
                    if (! $this->isReserved() || ! $this->classSession) {
                        return false;
                    }
                    $startsAt = $this->classSession->startsAt();

                    return $startsAt !== null && $startsAt->isPast();
                } catch (\Exception) {
                    return false;
                }
            },
        );
    }

    protected function canMarkMissed(): Attribute
    {
        return Attribute::make(
            get: function () {
                try {
                    if (! $this->isReserved() || ! $this->classSession) {
                        return false;
                    }
                    $endsAt = $this->classSession->endsAt();

                    return $endsAt !== null && $endsAt->isPast();
                } catch (\Exception) {
                    return false;
                }
            },
        );
    }

    protected function isRefundable(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->can_cancel,
        );
    }

    protected function attendanceRequired(): Attribute
    {
        return Attribute::make(
            get: function () {
                try {
                    if (! $this->classSession) {
                        return false;
                    }

                    return $this->is_reserved && $this->classSession->starts_soon;
                } catch (\Exception) {
                    return false;
                }
            },
        );
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function cancelledByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_admin_id');
    }

    public function attendanceUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attendance_updated_by');
    }
}
