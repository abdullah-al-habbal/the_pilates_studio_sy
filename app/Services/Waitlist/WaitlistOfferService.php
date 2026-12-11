<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Enums\Api\ErrorCodeEnum;
use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistOfferStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Events\Waitlist\WaitlistEntryBooked;
use App\Events\Waitlist\WaitlistOfferEnded;
use App\Events\Waitlist\WaitlistOfferSent;
use App\Exceptions\WaitlistException;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WaitlistOffer;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistEntryEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistOfferEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistVacancyEloquentRepository;
use App\Services\BookingSession\BookingSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Transactional offer lifecycle. Lock order: class session, waitlist entries/offers/vacancies, bookings. */
final readonly class WaitlistOfferService
{
    public function __construct(
        private ClassSessionEloquentRepository $sessions,
        private WaitlistEntryEloquentRepository $entries,
        private WaitlistOfferEloquentRepository $offers,
        private WaitlistVacancyEloquentRepository $vacancies,
        private WaitlistEligibilityService $eligibility,
        private WaitlistTimingService $timing,
        private WaitlistAdminAlertService $alerts,
        private BookingSessionService $bookingSessions,
    ) {}

    public function dispatchOffers(int $sessionId): int
    {
        return DB::transaction(function () use ($sessionId): int {
            $session = $this->sessions->findWithTrashedForUpdate($sessionId);
            if ($session === null || ! $session->isScheduled() || ! $session->is_upcoming) {
                return 0;
            }
            $sent = 0;
            foreach ($this->vacancies->openForSession($sessionId) as $candidate) {
                $vacancy = $this->vacancies->find($candidate->id, true);
                if ($vacancy === null || $vacancy->status !== WaitlistVacancyStatusEnum::OPEN || $this->offers->hasPendingForVacancy($vacancy->id)) {
                    continue;
                }
                $queue = $this->entries->liveForSession($sessionId, true);
                $eligible = $queue->filter(fn (WaitlistEntry $entry): bool => $entry->status === WaitlistEntryStatusEnum::WAITING && $entry->user && $this->eligibility->canTakeSeat($entry->user));
                $mode = $this->timing->modeFor($session, $eligible->count());
                if ($mode === WaitlistVacancyModeEnum::URGENT) {
                    if ($vacancy->mode !== WaitlistVacancyModeEnum::URGENT) {
                        $this->vacancies->update($vacancy, ['mode' => WaitlistVacancyModeEnum::URGENT]);
                    }
                    DB::afterCommit(fn () => $this->alerts->urgentVacancy($vacancy->refresh()));
                    continue;
                }
                $entry = $eligible->first();
                if ($entry === null) {
                    continue;
                }
                $expiresAt = $this->timing->offerExpiresAt($session);
                if ($expiresAt === null || $expiresAt->lessThanOrEqualTo(now())) {
                    continue;
                }
                $offer = $this->offers->create([
                    'vacancy_id' => $vacancy->id,
                    'entry_id' => $entry->id,
                    'status' => WaitlistOfferStatusEnum::PENDING,
                    'offered_at' => now(),
                    'expires_at' => $expiresAt,
                ]);
                $this->entries->update($entry, ['status' => WaitlistEntryStatusEnum::OFFERED]);
                DB::afterCommit(fn () => event(new WaitlistOfferSent($offer->id)));
                $sent++;
            }

            return $sent;
        });
    }

    /**
     * The client takes the seat offered to them. The reservation goes through
     * BookingSessionService::reserve (credits, duplicate and capacity rules), whose onSeatTaken
     * accepts the offer, fills its vacancy and ends the entry as `booked`.
     *
     * @throws WaitlistException
     */
    public function accept(User $user, int $entryId): WaitlistEntry
    {
        $result = DB::transaction(function () use ($user, $entryId): WaitlistEntry|string {
            $probe = $this->entries->find($entryId) ?? throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
            $session = $this->sessions->findWithTrashedForUpdate($probe->class_session_id)
                ?? throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
            $entry = $this->entries->findForSession($session->id, $entryId, true);

            if ($entry === null || (int) $entry->user_id !== (int) $user->id) {
                throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
            }

            if (! $entry->isLive()) {
                throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_CLOSED);
            }

            $offer = $this->offers->findPendingForEntry($entryId, true)
                ?? throw new WaitlistException(ErrorCodeEnum::WAITLIST_NO_PENDING_OFFER);

            if (! $offer->expires_at->isFuture()) {
                // Expire it now (committed), then refuse: the seat goes to the next client.
                $this->end($offer, $entry, WaitlistOfferStatusEnum::EXPIRED, WaitlistEntryStatusEnum::OFFER_EXPIRED);

                return 'expired';
            }

            $booking = $this->eligibility->activeBookingFor($user)
                ?? throw new WaitlistException(ErrorCodeEnum::NO_ACTIVE_BOOKING);

            try {
                $this->bookingSessions->reserve((int) $booking->id, (int) $session->id, claimOfferId: (int) $offer->id);
            } catch (ValidationException $e) {
                throw new WaitlistException(ErrorCodeEnum::NO_ACTIVE_BOOKING, collect($e->errors())->flatten()->first());
            }

            return $entry->refresh();
        });

        if ($result === 'expired') {
            throw new WaitlistException(ErrorCodeEnum::WAITLIST_OFFER_EXPIRED);
        }

        return $result;
    }

    /**
     * @throws WaitlistException
     */
    public function decline(User $user, int $entryId): WaitlistEntry
    {
        $entry = $this->endForUser($user, $entryId, WaitlistOfferStatusEnum::DECLINED, WaitlistEntryStatusEnum::DECLINED);
        $this->dispatchOffers((int) $entry->class_session_id);

        return $entry;
    }

    /**
     * Staff book a free seat for a waiting client: the one given, or the first eligible in line.
     * A pending offer the client holds counts as claimed by staff.
     *
     * @throws WaitlistException
     */
    public function assignByAdmin(int $sessionId, ?int $entryId, User $admin): WaitlistEntry
    {
        return DB::transaction(function () use ($sessionId, $entryId, $admin): WaitlistEntry {
            $session = $this->sessions->findWithTrashedForUpdate($sessionId)
                ?? throw new WaitlistException(ErrorCodeEnum::NOT_FOUND, __('waitlist.states.not_found'));

            if ($session->trashed() || ! $session->isScheduled() || ! $session->is_upcoming) {
                throw new WaitlistException(ErrorCodeEnum::WAITLIST_NOT_AVAILABLE, __('waitlist.states.started'));
            }

            if ((int) $session->total_spots - $this->sessions->countReserved($sessionId) <= 0) {
                throw new WaitlistException(ErrorCodeEnum::WAITLIST_NO_FREE_SPOT);
            }

            $queue = $this->entries->liveForSession($sessionId, true);
            $entry = $entryId === null
                ? $queue->first(fn (WaitlistEntry $e): bool => $e->user !== null && $this->eligibility->canTakeSeat($e->user))
                : $queue->first(fn (WaitlistEntry $e): bool => (int) $e->id === $entryId);

            if ($entry === null) {
                if ($entryId === null) {
                    throw new WaitlistException(ErrorCodeEnum::NO_ACTIVE_BOOKING, __('waitlist.admin.no_eligible'));
                }

                throw new WaitlistException(
                    $this->entries->findForSession($sessionId, $entryId) === null ? ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND : ErrorCodeEnum::WAITLIST_ENTRY_CLOSED,
                );
            }

            $user = $entry->user;

            if ($user === null || $user->trashed() || $user->status === UserStatusEnum::DEACTIVATED) {
                throw new WaitlistException(ErrorCodeEnum::DEACTIVATED_USER);
            }

            if ($user->status === UserStatusEnum::FROZEN) {
                throw new WaitlistException(ErrorCodeEnum::FROZEN_USER);
            }

            $booking = $this->eligibility->activeBookingFor($user)
                ?? throw new WaitlistException(ErrorCodeEnum::NO_ACTIVE_BOOKING);

            try {
                $row = $this->bookingSessions->reserve((int) $booking->id, $sessionId, byAdmin: true);
            } catch (ValidationException $e) {
                throw new WaitlistException(ErrorCodeEnum::NO_ACTIVE_BOOKING, collect($e->errors())->flatten()->first());
            }

            // onSeatTaken ended the entry: `booked_by_admin` when it held an offer, otherwise
            // `booked_directly`. From the waitlist tab it is always a staff booking.
            $entry->refresh();

            if ($entry->status !== WaitlistEntryStatusEnum::BOOKED_BY_ADMIN) {
                $entry = $this->entries->update($entry, ['status' => WaitlistEntryStatusEnum::BOOKED_BY_ADMIN]);
                $bookedId = (int) $entry->id;
                DB::afterCommit(fn () => event(new WaitlistEntryBooked($bookedId)));
            }

            Log::info('[Waitlist] Seat assigned by staff', [
                'entry_id' => $entry->id,
                'class_session_id' => $sessionId,
                'booking_session_id' => $row->id,
                'admin_id' => $admin->id,
            ]);

            return $entry;
        });
    }

    public function expireDue(): int
    {
        $expired = 0;
        foreach ($this->offers->due() as $candidate) {
            $entry = DB::transaction(function () use ($candidate): ?WaitlistEntry {
                $probe = $this->entries->find($candidate->entry_id);
                if ($probe === null) {
                    return null;
                }
                $this->sessions->findWithTrashedForUpdate($probe->class_session_id);
                $offer = $this->offers->findPendingForEntry($probe->id, true);
                $entry = $this->entries->findForSession($probe->class_session_id, $probe->id, true);
                if ($offer === null || $entry === null || $offer->expires_at->isFuture()) {
                    return null;
                }

                return $this->end($offer, $entry, WaitlistOfferStatusEnum::EXPIRED, WaitlistEntryStatusEnum::OFFER_EXPIRED);
            });
            if ($entry !== null) {
                $expired++;
                $this->dispatchOffers((int) $entry->class_session_id);
            }
        }

        return $expired;
    }

    private function endForUser(User $user, int $entryId, WaitlistOfferStatusEnum $offerStatus, WaitlistEntryStatusEnum $entryStatus): WaitlistEntry
    {
        return DB::transaction(function () use ($user, $entryId, $offerStatus, $entryStatus): WaitlistEntry {
            $probe = $this->entries->find($entryId) ?? throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
            $this->sessions->findWithTrashedForUpdate($probe->class_session_id);
            $entry = $this->entries->findForSession($probe->class_session_id, $entryId, true);
            if ($entry === null || (int) $entry->user_id !== (int) $user->id) {
                throw new WaitlistException(ErrorCodeEnum::WAITLIST_ENTRY_NOT_FOUND);
            }
            $offer = $this->offers->findPendingForEntry($entryId, true);
            if ($offer === null) {
                throw new WaitlistException(ErrorCodeEnum::WAITLIST_NO_PENDING_OFFER);
            }

            return $this->end($offer, $entry, $offerStatus, $entryStatus);
        });
    }

    private function end(WaitlistOffer $offer, WaitlistEntry $entry, WaitlistOfferStatusEnum $offerStatus, WaitlistEntryStatusEnum $entryStatus): WaitlistEntry
    {
        $now = now();
        $this->offers->update($offer, ['status' => $offerStatus, 'responded_at' => $now]);
        $entry = $this->entries->update($entry, ['status' => $entryStatus, 'resolved_at' => $now]);
        DB::afterCommit(fn () => event(new WaitlistOfferEnded($offer->id)));

        return $entry;
    }
}
