<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Exceptions\RecordRefusedException;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\User;
use App\Records\Action;
use App\Records\Field;
use App\Records\Lookup;
use App\Records\Screen;
use App\Services\BookingSession\BookingSessionService;
use App\Support\Time\StudioTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Seats booked in class sessions. Every change goes through BookingSessionService, so credits and
 * capacity stay right: there is no editing of a row, only reserve, attend, swap, cancel and delete.
 */
final class BookingSessionsScreen extends Screen
{
    public function key(): string
    {
        return 'booking-sessions';
    }

    public function group(): string
    {
        return 'studio';
    }

    public function model(): string
    {
        return BookingSession::class;
    }

    public function query(): Builder
    {
        return parent::query()->with(['booking.user', 'classSession.class.category']);
    }

    public function searchable(): array
    {
        return ['id', 'booking_id', 'status', 'booking.user.fullname', 'classSession.class.title'];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'date' => [$this->text('sort_date'), fn (Builder $query) => $query->orderByDesc(ClassSession::query()->select('date')->whereColumn('class_sessions.id', 'booking_sessions.class_session_id'))->orderByDesc('id')],
            'person' => [$this->text('sort_person'), fn (Builder $query) => $query->orderBy(User::query()->select('fullname')->join('bookings', 'users.id', '=', 'bookings.user_id')->whereColumn('bookings.id', 'booking_sessions.booking_id')->limit(1))],
            'cancelled' => [$this->text('sort_cancelled'), fn (Builder $query) => $query->orderByDesc('cancelled_at')->orderByDesc('id')],
        ];
    }

    public function filters(): array
    {
        return [
            'status' => [
                'label' => $this->text('status'),
                'options' => BookingSessionStatusEnum::options(),
                'apply' => fn (Builder $query, string $value) => $query->where('status', $value),
            ],
            'person' => $this->personFilter(fn (Builder $query, string $value) => $query->whereHas('booking', fn (Builder $booking) => $booking->where('user_id', $value))),
            'class' => $this->lookupFilter($this->text('class'), 'classes', fn (Builder $query, string $value) => $query->whereHas('classSession', fn (Builder $session) => $session->where('class_id', $value))),
            'booking' => $this->lookupFilter($this->text('booking'), 'booked', fn (Builder $query, string $value) => $query->where('booking_id', $value)),
            'from' => $this->dateFilter($this->text('from'), fn (Builder $query, string $value) => $query->whereHas('classSession', fn (Builder $session) => $session->whereDate('date', '>=', $value))),
            'until' => $this->dateFilter($this->text('until'), fn (Builder $query, string $value) => $query->whereHas('classSession', fn (Builder $session) => $session->whereDate('date', '<=', $value))),
        ];
    }

    public static function sessionLabel(?ClassSession $session): string
    {
        if ($session === null) {
            return '—';
        }

        $title = (string) $session->class?->getTranslation('title', app()->getLocale());

        return trim("{$title} · " . StudioTime::dateText($session->date) . ', ' . StudioTime::clock($session->start_time), ' ·');
    }

    public function lookups(): array
    {
        return [
            'people' => $this->people(),
            'classes' => new Lookup(fn (): Builder => Classes::query()->latest('id'), ['title'], fn (Classes $class): string => $this->translated($class, 'title')),
            'booked' => new Lookup(
                fn (): Builder => Booking::query()->with('user:id,fullname')->whereHas('bookingSessions')->latest('id'),
                ['id', 'user.fullname', 'user.phone_number'],
                fn (Booking $booking): string => "#{$booking->id} · " . ($booking->user?->fullname ?? '—'),
            ),
            // Bookings a seat can be taken from, and sessions it can be booked in.
            'bookings' => new Lookup(
                fn (): Builder => Booking::query()->with('user:id,fullname')->where('status', BookingStatusEnum::ACTIVE->value)->where('remaining_credits', '>', 0)->latest('id'),
                ['id', 'user.fullname', 'user.phone_number'],
                fn (Booking $booking): string => "#{$booking->id} · " . ($booking->user?->fullname ?? '—') . " ({$booking->remaining_credits})",
            ),
            'sessions' => new Lookup(
                fn (): Builder => ClassSession::query()->with('class')->where('status', ClassSessionStatusEnum::SCHEDULED->value)
                    ->whereDate('date', '>=', now()->toDateString())->orderBy('date')->orderBy('start_time'),
                ['date', 'class.title'],
                fn (ClassSession $session): string => self::sessionLabel($session),
            ),
        ];
    }

    private function statusBadge(BookingSession $record): array
    {
        return [(string) $record->status->getLabel(), $record->status === BookingSessionStatusEnum::RESERVED ? 'success' : 'danger'];
    }

    public function card(Model $record): array
    {
        $attendance = $record->hasRecordedAttendance() ? $record->attendance_status?->value : null;

        return [
            'title' => $record->booking?->user?->fullname ?? "#{$record->id}",
            'subtitle' => self::sessionLabel($record->classSession),
            'badges' => [
                $this->statusBadge($record),
                ...(in_array($attendance, ['attended', 'missed'], true) ? [[$this->text($attendance), $attendance === 'attended' ? 'success' : 'warning']] : []),
            ],
            'lines' => [
                [$this->text('number'), (string) $record->id],
                [$this->text('booking'), (string) $record->booking_id],
            ],
        ];
    }

    public function canCreate(): bool
    {
        return Gate::allows('create', BookingSession::class);
    }

    public function canEdit(Model $record): bool
    {
        return false;
    }

    public function fields(?Model $record): array
    {
        if ($record !== null) {
            return [];
        }

        $lookups = $this->lookups();

        return [
            Field::make('lookup', 'booking_id', $this->text('booking'))->required()->lookup('bookings', $lookups['bookings'])->hint($this->text('booking_hint')),
            Field::make('lookup', 'class_session_id', $this->text('session'))->required()->lookup('sessions', $lookups['sessions']),
        ];
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        return app(BookingSessionService::class)->reserve((int) $data['booking_id'], (int) $data['class_session_id'], byAdmin: true);
    }

    public function actions(Model $record): array
    {
        if (! $record->isReserved()) {
            return [];
        }

        $actions = [];

        if (Gate::allows('markAttendance', $record)) {
            $actions[] = Action::make('attended', $this->text('mark_attended'), 'primary')->confirm($this->text('attended_confirm'));
            $actions[] = Action::make('missed', $this->text('mark_missed'))->confirm($this->text('missed_confirm'));
        }

        if (Gate::allows('swap', $record)) {
            $actions[] = Action::make('swap', $this->text('swap'))->confirm($this->text('swap_confirm'))->fields([
                Field::make('lookup', 'new_class_session_id', $this->text('new_session'))->required()->lookup('sessions', $this->lookups()['sessions']),
            ]);
        }

        if (Gate::allows('cancel', $record)) {
            $actions[] = Action::make('cancel', $this->text('cancel'), 'danger')->confirm($this->text('cancel_confirm'))->fields([
                Field::make('textarea', 'reason', $this->text('reason'))->max(500),
            ]);
        }

        return $actions;
    }

    public function run(Model $record, string $action, array $data, User $actor): string
    {
        $service = app(BookingSessionService::class);

        try {
            if ($action === 'cancel') {
                $service->cancel($record->id, $actor, adminOverride: true, reason: $data['reason'] ?? null);
            } else {
                $item = ['booking_session_id' => $record->id, 'status' => $action === 'swap' ? 'swap' : $action];

                if ($action === 'swap') {
                    $item['new_class_session_id'] = (int) $data['new_class_session_id'];
                }

                $service->applyBatch($record->booking_id, [$item], $actor);
            }
        } catch (ValidationException $e) {
            throw new RecordRefusedException(collect($e->errors())->flatten()->first() ?? $this->common('errors.failed'));
        }

        return $this->text("done_{$action}");
    }

    public function canDelete(Model $record): bool|string
    {
        return Gate::allows('delete', $record);
    }

    /** The credit goes back with the reservation. */
    public function delete(Model $record, User $actor): void
    {
        app(BookingSessionService::class)->deleteReservation($record);
    }

    public function detail(Model $record): array
    {
        $booking = $record->booking;
        $session = $record->classSession;

        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('number'), (string) $record->id],
                [$this->text('status'), (string) $record->status->getLabel()],
                [$this->text('cancelled_at'), $this->date($record->cancelled_at, true)],
                [$this->text('reason'), $record->cancellation_reason],
            ]],
            ['title' => $this->text('booking_details'), 'items' => [
                [$this->text('booking'), (string) $record->booking_id],
                [$this->text('person'), $booking?->user?->fullname],
                [$this->text('booking_status'), (string) $booking?->status?->getLabel()],
                [$this->text('credits'), $booking ? "{$booking->remaining_credits} / {$booking->total_credits}" : null],
            ]],
            ['title' => $this->text('session_details'), 'items' => [
                [$this->text('class'), (string) $session?->class?->getTranslation('title', app()->getLocale())],
                [$this->text('category'), $this->translated($session?->class?->category, 'name')],
                [$this->text('session'), self::sessionLabel($session)],
                [$this->text('spots'), (string) $session?->available_spots],
            ]],
            $this->timestamps($record),
        ]];
    }
}
