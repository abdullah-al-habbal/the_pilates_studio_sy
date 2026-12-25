<?php

// filePath: app/Services/BookingSession/BookingSessionService.php

declare(strict_types=1);

namespace App\Services\BookingSession;

use App\Enums\AttendanceStatusEnum;
use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyFilledViaEnum;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\BookingSession\BookingSessionEloquentRepository;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Repositories\Eloquent\Package\PackageEloquentRepository;
use App\Repositories\Eloquent\User\UserEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistOfferEloquentRepository;
use App\Services\AppSetting\AppSettingService;
use App\Services\Booking\BookingService;
use App\Services\ClassSession\ClassSessionService;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Services\Log\LoggingService;
use App\Services\Waitlist\WaitlistService;
use App\Support\Time\StudioTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingSessionService
{
    private const CANCELLATION_USER_INITIATED = 0;

    private const CANCELLATION_ADMIN_OVERRIDE = 1;

    public function __construct(
        private readonly BookingSessionEloquentRepository $repository,
        private readonly BookingEloquentRepository $bookingRepo,
        private readonly ClassSessionEloquentRepository $classSessionRepo,
        private readonly PackageEloquentRepository $packageRepo,
        private readonly UserEloquentRepository $userRepo,
        private readonly BookingService $bookingService,
        private readonly ClassSessionService $classSessionService,
        private readonly LoggingService $logger,
        private readonly PricingService $pricingService,
        private readonly AppSettingService $appSettings,
        private readonly CancellationPolicyService $cancellationPolicy,
        private readonly PurchasePaymentService $purchasePayments,
        private readonly WaitlistService $waitlist,
        private readonly WaitlistOfferEloquentRepository $waitlistOffers,
    ) {}

    public function listUserSessions(int $userId, array $filters = []): LengthAwarePaginator
    {
        $this->logger->info('Listing user sessions', ['user_id' => $userId]);

        return $this->repository->listUserSessions($userId, $filters);
    }

    public function findUserSession(int $userId, int $id): BookingSession
    {
        return $this->repository->findByUser($userId, $id)
            ?? throw new ModelNotFoundException;
    }

    /**
     * Cancels a reservation and gives the credit back.
     *
     * Locks are taken in the same order as reserve(): class session, reservation, booking.
     * A caller who may not cancel this reservation gets "not found", so ids cannot be probed.
     * Only an admin actor can use the override, and even then not once the class has started.
     */
    public function cancel(
        int $bookingSessionId,
        User $actor,
        bool $adminOverride = false,
        ?string $reason = null,
    ): BookingSession {
        $isOverride = $adminOverride && $actor->isAdmin();

        $this->logger->info('Cancelling booking session', [
            'session_id' => $bookingSessionId,
            'actor_id' => $actor->id,
            'admin_override' => $isOverride,
        ]);

        return DB::transaction(function () use ($bookingSessionId, $actor, $isOverride, $reason): BookingSession {
            $probe = $this->repository->find($bookingSessionId) ?? throw $this->notFound($bookingSessionId);

            $classSession = $this->classSessionService->find($probe->class_session_id, true);

            $bookingSession = $this->repository->find($bookingSessionId, true) ?? throw $this->notFound($bookingSessionId);

            if (! Gate::forUser($actor)->allows('cancel', $bookingSession)) {
                $this->logger->warning('Cancel denied for booking session', [
                    'session_id' => $bookingSessionId,
                    'actor_id' => $actor->id,
                ]);

                throw $this->notFound($bookingSessionId);
            }

            return $this->cancelLocked($bookingSession, $classSession, $actor, $isOverride, $reason);
        });
    }

    /**
     * Cancels several reservations of one booking, or marks attendance, in a single transaction.
     * One invalid item aborts the whole batch. Every item must belong to $bookingId, otherwise it
     * is reported as not found. Locks: class sessions (by id), reservations (by id), then booking.
     *
     * @param  array<int, array{booking_session_id: int, status: string, override?: bool, reason?: string|null}>  $items
     */
    public function applyBatch(int $bookingId, array $items, User $admin): void
    {
        if (! $admin->isAdmin()) {
            throw $this->notFound($bookingId);
        }

        $this->logger->info('Applying booking session batch', [
            'booking_id' => $bookingId,
            'actor_id' => $admin->id,
            'items' => count($items),
        ]);

        DB::transaction(function () use ($bookingId, $items, $admin): void {
            $byId = [];
            $adds = [];
            foreach ($items as $item) {
                if (empty($item['booking_session_id'])) {
                    $adds[] = $item;

                    continue;
                }
                if (isset($byId[(int) $item['booking_session_id']])) {
                    throw ValidationException::withMessages(['items' => 'A reservation can only appear once in a batch.']);
                }
                $byId[(int) $item['booking_session_id']] = $item;
            }

            $probes = [];
            foreach (array_keys($byId) as $id) {
                $probe = $this->repository->find($id);
                if ($probe === null || (int) $probe->booking_id !== $bookingId) {
                    throw $this->notFound($id);
                }
                $probes[$id] = $probe;
            }

            $classSessions = [];
            $classIds = collect($probes)->pluck('class_session_id')->map(intval(...))
                ->merge(collect($adds)->pluck('class_session_id')->map(intval(...)))
                ->merge(collect($byId)->pluck('new_class_session_id')->filter()->map(intval(...)))
                ->unique()->sort()->values();
            foreach ($classIds as $classId) {
                $classSessions[$classId] = $this->classSessionService->find($classId, true);
            }

            $locked = [];
            $ids = array_keys($byId);
            sort($ids);
            foreach ($ids as $id) {
                $locked[$id] = $this->repository->find($id, true) ?? throw $this->notFound($id);
            }

            $booking = $this->bookingService->find($bookingId, true);

            if ($booking->status === BookingStatusEnum::CANCELLED) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Sessions of a cancelled or refunded package cannot be changed.',
                ]);
            }

            foreach ($ids as $id) {
                $item = $byId[$id];
                $bookingSession = $locked[$id]->refresh();
                $classSession = $classSessions[(int) $bookingSession->class_session_id];

                try {
                    match ($item['status']) {
                        'cancelled' => $this->cancelLocked(
                            $bookingSession,
                            $classSession,
                            $admin,
                            (bool) ($item['override'] ?? false),
                            $item['reason'] ?? null,
                        ),
                        'late_cancelled' => $this->lateCancelLocked($bookingSession, $classSession, $admin),
                        'swap' => $this->swapLocked(
                            $bookingSession,
                            $classSession,
                            $classSessions[(int) ($item['new_class_session_id'] ?? 0)] ?? throw ValidationException::withMessages(['new_class_session_id' => 'Choose the class to swap to.']),
                            $admin,
                            (bool) ($item['override'] ?? false),
                            $item['reason'] ?? null,
                        ),
                        'attended', 'missed' => $this->applyAttendanceLocked(
                            $bookingSession,
                            AttendanceStatusEnum::from($item['status']),
                            $admin,
                        ),
                        default => throw ValidationException::withMessages(['status' => 'Unknown status.']),
                    };
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        "items.{$id}" => collect($e->errors())->flatten()->first() ?? 'Invalid change.',
                    ]);
                }
            }

            foreach ($adds as $index => $item) {
                try {
                    $this->addLocked(
                        $bookingId,
                        $classSessions[(int) $item['class_session_id']],
                        (string) ($item['status'] ?? 'reserved'),
                        $admin,
                    );
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        "adds.{$index}" => collect($e->errors())->flatten()->first() ?? 'Invalid change.',
                    ]);
                }
            }
        });
    }

    /**
     * Cancels one reservation (credit restored) and books another class on the same package.
     */
    private function swapLocked(
        BookingSession $bookingSession,
        ClassSession $oldClass,
        ClassSession $newClass,
        User $admin,
        bool $isOverride,
        ?string $reason,
    ): void {
        $this->cancelLocked($bookingSession, $oldClass, $admin, $isOverride, $reason);

        $this->addLocked((int) $bookingSession->booking_id, $newClass, 'reserved', $admin);
    }

    /**
     * Adds a class to an existing package: a future class is reserved, a past one is recorded as
     * attended or missed. Each add uses one credit; the same rules as a normal reservation apply.
     */
    private function addLocked(int $bookingId, ClassSession $classSession, string $status, User $admin): void
    {
        if (! in_array($status, ['reserved', 'attended', 'missed'], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }

        $booking = $this->bookingService->find($bookingId, true);

        if (in_array($booking->status, [BookingStatusEnum::CANCELLED, BookingStatusEnum::FROZEN], true)) {
            throw ValidationException::withMessages(['booking_id' => 'Classes cannot be added to a cancelled or frozen package.']);
        }

        if ($classSession->status === ClassSessionStatusEnum::CANCELLED) {
            throw ValidationException::withMessages(['class_session_id' => 'This class has been cancelled.']);
        }

        $this->assertBookingHasCredits($booking);
        $this->assertNoDuplicateSessionForUser($booking->user_id, $classSession->id);

        $started = $this->cancellationPolicy->hasStarted($classSession);

        if ($status === 'reserved') {
            if ($started) {
                throw ValidationException::withMessages(['class_session_id' => 'This class has already started. Add it as attended or missed.']);
            }
            $this->assertBookingIsValid($booking);
            $this->assertSessionHasAvailableSpots($classSession, staffOrOffer: true);
        } elseif (! $started) {
            throw ValidationException::withMessages(['class_session_id' => 'Attendance can only be recorded for a class that has started.']);
        }

        $this->bookingService->decrementCredits($booking);
        $booking->refresh();

        if (! $this->bookingService->hasCreditsRemaining($booking)) {
            $this->bookingService->updateStatus($booking, BookingStatusEnum::EXHAUSTED);
        }

        $row = $this->repository->reviveCancelled($bookingId, $classSession->id)
            ?? $this->repository->create([
                'booking_id' => $bookingId,
                'class_session_id' => $classSession->id,
                'status' => BookingSessionStatusEnum::RESERVED,
            ]);

        if ($status === 'reserved') {
            // The class session row is locked by applyBatch.
            $this->waitlist->onSeatTaken(
                $classSession,
                (int) $booking->user_id,
                (int) $booking->id,
                (int) $row->id,
                WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN,
            );
        }

        if ($status === 'attended') {
            $this->repository->markAttended($row->id, $admin->id);
        } elseif ($status === 'missed') {
            $this->repository->markMissed($row->id, $admin->id);
        }
    }

    /**
     * A cancellation inside the 24h window: the reservation stays, is recorded as a late cancellation
     * (BookingSession::LATE_CANCELLATION, never a no-show) and the credit remains spent.
     */
    private function lateCancelLocked(BookingSession $bookingSession, ClassSession $classSession, User $admin): void
    {
        if (! $bookingSession->isReserved()) {
            throw ValidationException::withMessages(['status' => 'Only a reserved session can be marked as a late cancellation.']);
        }

        if ($bookingSession->attended_at !== null || $bookingSession->isAttended()) {
            throw ValidationException::withMessages(['status' => 'Attendance has already been recorded for this session.']);
        }

        if (! $this->cancellationPolicy->isInsideWindow($classSession)) {
            throw ValidationException::withMessages(['status' => 'This class is still outside the 24h window. Cancel it normally to restore the credit.']);
        }

        $this->repository->markLateCancelled($bookingSession->id, $admin->id);
    }

    private function applyAttendanceLocked(BookingSession $bookingSession, AttendanceStatusEnum $status, User $admin): void
    {
        $bookingSession->loadMissing('classSession');

        if (! $bookingSession->isReserved()) {
            throw ValidationException::withMessages(['status' => 'Attendance cannot be set on a cancelled session.']);
        }

        if ($bookingSession->attendance_status === $status && $bookingSession->hasRecordedAttendance()) {
            return;
        }

        $allowed = $status === AttendanceStatusEnum::ATTENDED
            ? $bookingSession->can_mark_attended
            : $bookingSession->can_mark_missed;

        if (! $allowed) {
            throw ValidationException::withMessages(['status' => 'This class has not reached the point where attendance can be set.']);
        }

        $this->toggleAttendance($bookingSession->id, $status, $admin->id);
    }

    private function cancelLocked(
        BookingSession $bookingSession,
        ClassSession $classSession,
        User $actor,
        bool $isOverride,
        ?string $reason,
    ): BookingSession {
        $isOverride = $isOverride && $actor->isAdmin();

        if ($bookingSession->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => 'Session is already cancelled.',
            ]);
        }

        if ($bookingSession->attended_at !== null) {
            throw ValidationException::withMessages([
                'status' => 'Attendance has already been recorded for this session.',
            ]);
        }

        $this->cancellationPolicy->assertCancellable($classSession, $isOverride);

        $booking = $this->bookingService->find($bookingSession->booking_id, true);

        $this->repository->markCancelled(
            id: $bookingSession->id,
            actorId: $actor->id,
            adminId: $actor->isAdmin() ? $actor->id : null,
            cancellationType: $isOverride ? self::CANCELLATION_ADMIN_OVERRIDE : self::CANCELLATION_USER_INITIATED,
            reason: $reason,
        );

        $this->bookingService->restoreCreditAfterCancellation($booking);

        // The class session row is locked by every caller (cancel, applyBatch, swap).
        $this->waitlist->onSeatsFreed($classSession, 1, WaitlistVacancySourceEnum::CANCELLATION, $bookingSession->id);

        return $bookingSession->refresh();
    }

    /**
     * Deletes a reservation row and gives its credit back, so deleting from an admin table cannot
     * silently burn a client's credit. Cancelled rows already restored theirs.
     */
    public function deleteReservation(BookingSession $bookingSession): void
    {
        DB::transaction(function () use ($bookingSession): void {
            // Lock order matches reserve(): class session, then booking, then the reservation.
            $classSession = $this->classSessionRepo->findWithTrashedForUpdate($bookingSession->class_session_id);
            $booking = $this->bookingService->find($bookingSession->booking_id, true);
            $row = BookingSession::query()->lockForUpdate()->find($bookingSession->id);

            if ($row === null) {
                return;
            }

            $holdsCredit = $row->isReserved();
            $row->delete();

            if ($holdsCredit) {
                $this->bookingService->restoreCreditAfterCancellation($booking);

                if ($classSession !== null) {
                    $this->waitlist->onSeatsFreed($classSession, 1, WaitlistVacancySourceEnum::RESERVATION_DELETED);
                }
            }

            $this->logger->info('Booking session deleted', ['booking_session_id' => $row->id, 'credit_restored' => $holdsCredit]);
        });
    }

    private function notFound(int $bookingSessionId): ModelNotFoundException
    {
        return (new ModelNotFoundException)->setModel(BookingSession::class, [$bookingSessionId]);
    }

    public function markAttended(int $bookingSessionId, ?int $updatedByAdminId = null): void
    {
        $this->logger->info('Marking session attended', ['session_id' => $bookingSessionId]);
        $this->repository->markAttended($bookingSessionId, $updatedByAdminId);
    }

    public function markMissed(int $bookingSessionId, ?int $updatedByAdminId = null): void
    {
        $this->logger->info('Marking session missed', ['session_id' => $bookingSessionId]);
        $this->repository->markMissed($bookingSessionId, $updatedByAdminId);
    }

    public function toggleAttendance(int $bookingSessionId, AttendanceStatusEnum $status, ?int $updatedByAdminId = null): void
    {
        $this->logger->info('Toggling attendance', [
            'session_id' => $bookingSessionId,
            'status' => $status->value,
        ]);

        if ($status === AttendanceStatusEnum::ATTENDED) {
            $this->repository->markAttended($bookingSessionId, $updatedByAdminId);
        } else {
            $this->repository->markMissed($bookingSessionId, $updatedByAdminId);
        }
    }

    public function oneTimeAttend(int $userId, int $classSessionId, ?int $createdBy = null): void
    {
        DB::transaction(function () use ($userId, $classSessionId, $createdBy): void {

            $classSession = $this->classSessionRepo->findOrFailForUpdate($classSessionId);

            $alreadyAttending = $this->repository->existsForUserAndClassSession($userId, $classSessionId);

            if ($alreadyAttending) {
                return;
            }

            // Reconcile before looking: a row past its expiry that still says active is useless
            // to spend from, yet still holds unique_active_booking_per_user — so without this the
            // lookup below returns null, the walk-in branch inserts a second active row, and the
            // insert dies on the index with nothing catching it.
            $this->bookingRepo->expireStaleActiveBookings($userId);

            $booking = $this->bookingRepo->findActiveWithCreditsForUser($userId);

            if (! $booking) {
                // Deliberately NOT widening the lookup above to the index predicate: spending a
                // credit from an expired booking would be wrong. If something still occupies the
                // index after reconciliation it is a valid booking, and creating a walk-in
                // alongside it is what the constraint exists to prevent.
                $blocking = $this->bookingRepo->findBlockingActiveBooking($userId, lock: true);

                if ($blocking !== null) {
                    throw ValidationException::withMessages([
                        'user_id' => __('dashboard.operations_ui.errors.active_booking_exists', [
                            'package_name' => $blocking->package?->name ?? '—',
                            'remaining_credits' => $blocking->remaining_credits,
                        ]),
                    ]);
                }

                $price = $this->walkInPrice();
                $package = $this->packageRepo->findOrCreateWalkInPackage($price);

                $currencyId = $this->pricingService->getBaseCurrencyId();
                $paidAmount = $package->getPriceForCurrency($currencyId);

                if ($paidAmount === null) {
                    throw new \RuntimeException('Walk-in package has no base price configured.');
                }

                $booking = $this->bookingRepo->create([
                    'user_id' => $userId,
                    'package_id' => $package->id,
                    'total_credits' => 1,
                    'remaining_credits' => 1,
                    'status' => BookingStatusEnum::ACTIVE,
                    'created_by' => $createdBy,
                    'paid_amount' => $paidAmount,
                    'currency_id' => $currencyId,
                    'exchange_rate_snapshot' => $this->pricingService->getExchangeRateForSnapshot($currencyId),
                ]);

                // Walk-in price is charged in the base currency (rate 1): one exact ledger line.
                $this->purchasePayments->recordUnvalidatedSingleLine(
                    $booking,
                    PaymentEntry::TYPE_BOOKING,
                    $paidAmount,
                    $currencyId,
                    $paidAmount,
                    $createdBy !== null ? User::find($createdBy) : null,
                    now(),
                );
            }

            $this->bookingService->decrementCredits($booking);

            $row = $this->repository->reviveCancelled((int) $booking->id, $classSessionId)
                ?? $this->repository->create([
                    'booking_id' => $booking->id,
                    'class_session_id' => $classSessionId,
                    'status' => BookingSessionStatusEnum::RESERVED,
                ]);

            // Added ahead of time, the client has only reserved a seat: nobody has come yet.
            if ($classSession->isCheckInOpen()) {
                $this->repository->markAttended((int) $row->id, $createdBy);
            }

            $this->waitlist->onSeatTaken(
                $classSession,
                $userId,
                (int) $booking->id,
                (int) $row->id,
                WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN,
            );
        });
    }

    public function createWalkInUser(array $data): User
    {
        return $this->userRepo->create([
            'fullname' => $data['fullname'],
            'phone_number' => $data['phone_number'],
            'email' => $data['email'] ?? null,
            'password' => bcrypt($data['password'] ?? \Str::random(16)),
        ]);
    }

    private function findById(int $id, bool $lockForUpdate = false): BookingSession
    {
        return $this->repository->find($id, $lockForUpdate);
    }

    /**
     * @param  bool  $byAdmin  staff reserved the seat; recorded on any waitlist vacancy it takes
     */
    public function reserve(int $bookingId, int $classSessionId, bool $byAdmin = false, ?int $claimOfferId = null): BookingSession
    {
        $this->logger->info('Reserving session', [
            'booking_id' => $bookingId,
            'class_session_id' => $classSessionId,
        ]);

        return DB::transaction(function () use ($bookingId, $classSessionId, $byAdmin, $claimOfferId) {
            // Lock the class session BEFORE counting its reservations. The
            // capacity check used to run against an unlocked read, so two
            // concurrent requests for the last spot both passed it and then
            // serialised on the lock, and both inserted.
            //
            // Lock order is class session then booking, matching
            // oneTimeAttend(); the two used to acquire them in opposite orders,
            // which is a deadlock waiting to happen.
            $classSession = $this->classSessionService->find($classSessionId, true);

            $booking = $this->bookingService->find($bookingId, true);

            $this->assertBookingHasCredits($booking);
            $this->assertBookingIsValid($booking);
            $this->assertNoDuplicateSessionForUser($booking->user_id, $classSessionId);
            $offer = $claimOfferId !== null
                ? $this->waitlistOffers->findPendingByIdForUser($claimOfferId, (int) $booking->user_id, $classSessionId)
                : $this->waitlistOffers->pendingForUserAndSession((int) $booking->user_id, $classSessionId);
            if ($claimOfferId !== null && $offer === null) {
                throw ValidationException::withMessages(['class_session_id' => __('waitlist.errors.WAITLIST_NO_PENDING_OFFER')]);
            }
            $this->assertSessionHasAvailableSpots($classSession, $byAdmin || $offer !== null);

            $this->bookingService->decrementCredits($booking);
            $booking->refresh();

            if (! $this->bookingService->hasCreditsRemaining($booking)) {
                $this->bookingService->updateStatus($booking, BookingStatusEnum::EXHAUSTED);
            }

            $row = $this->repository->reviveCancelled($bookingId, $classSessionId)
                ?? $this->repository->create([
                    'booking_id' => $bookingId,
                    'class_session_id' => $classSessionId,
                    'status' => BookingSessionStatusEnum::RESERVED,
                ]);

            $this->waitlist->onSeatTaken(
                $classSession,
                (int) $booking->user_id,
                (int) $booking->id,
                (int) $row->id,
                $byAdmin ? WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN : WaitlistVacancyFilledViaEnum::PUBLIC_BOOKING,
            );

            return $row;
        });
    }

    public function countReservedAhead(): int
    {
        return $this->repository->countReservedAhead();
    }

    /** @return array{attended: int, missed: int, unmarked: int} */
    public function recentAttendance(int $days): array
    {
        return $this->repository->recentAttendance($days);
    }

    public function countMissedForMonth(int $month, int $year, int $untilDay = 31): int
    {
        return $this->repository->countMissedForMonth($month, $year, $untilDay);
    }

    public function getAttendanceTrend(int $days = 30): Collection
    {
        $sessions = $this->repository->getAttendanceTrend($days);

        $dates = collect();
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = StudioTime::now()->subDays($i)->toDateString();
            $dates->put($date, $sessions->get($date, 0));
        }

        return $dates;
    }

    private function assertNoDuplicateSessionForUser(int $userId, int $classSessionId): void
    {
        if ($this->repository->existsForUserAndClassSession($userId, $classSessionId)) {
            throw ValidationException::withMessages([
                'class_session_id' => 'This user has already reserved this session.',
            ]);
        }
    }

    private function assertSessionHasAvailableSpots(ClassSession $classSession, bool $staffOrOffer = false): void
    {
        if ($staffOrOffer ? $classSession->available_spots <= 0 : $classSession->bookableSpots() <= 0) {
            throw ValidationException::withMessages([
                'class_session_id' => 'This session is fully booked.',
            ]);
        }
    }

    private function assertBookingHasCredits(Booking $booking): void
    {
        if (! $this->bookingService->hasCreditsRemaining($booking)) {
            throw ValidationException::withMessages([
                'booking_id' => 'This booking has no remaining credits.',
            ]);
        }
    }

    private function assertBookingIsValid(Booking $booking): void
    {
        if ($booking->isExpired()) {
            throw ValidationException::withMessages([
                'booking_id' => 'This package has expired. New reservations are not permitted.',
            ]);
        }

        if ($booking->status !== BookingStatusEnum::ACTIVE) {
            throw ValidationException::withMessages([
                'booking_id' => 'This package is not in an active state.',
            ]);
        }
    }

    /**
     * Whole units of the base currency. A decimal saved by an older screen is cut, as it always was; a price that
     * is not a positive number stops the booking instead of charging a guess.
     */
    private function walkInPrice(): int
    {
        $stored = $this->appSettings->raw('walk_in_price');

        if ($stored !== null && (! is_numeric($stored) || (int) $stored < 1)) {
            throw ValidationException::withMessages(['user_id' => __('dashboard.operations_ui.errors.walk_in_price_invalid')]);
        }

        return (int) $this->appSettings->value('walk_in_price');
    }
}
