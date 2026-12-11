<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Booking;

use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use App\Models\Package;
use App\Models\PaymentEntry;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BookingEloquentRepository
{
    public function getRevenueByCurrency(
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
        ?int $creatorId = null,
    ): Collection {
        return $this->ledgerBookings($startDate, $endDate, $creatorId)
            ->selectRaw('payment_entries.currency_id as currency_id, SUM(payment_entries.amount) as total, COUNT(*) as count')
            ->groupBy('payment_entries.currency_id')
            ->get()
            ->map(fn ($item) => (object) [
                'currency_id' => (int) $item->currency_id,
                'total_revenue' => (int) $item->total,
                'booking_count' => (int) $item->count,
            ]);
    }

    /**
     * Revenue per currency AND applied rate, for exact base conversion (see LedgerBaseValueService).
     *
     * @return Collection<int, object{currency_id: int, rate: ?string, total: int}>
     */
    public function getRevenueByCurrencyAndRate(
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
        ?int $creatorId = null,
    ): Collection {
        return $this->ledgerBookings($startDate, $endDate, $creatorId)
            ->selectRaw('payment_entries.currency_id as currency_id, payment_entries.rate_applied as rate, SUM(payment_entries.amount) as total')
            ->groupBy('payment_entries.currency_id', 'payment_entries.rate_applied')
            ->get()
            ->map(fn ($row) => (object) ['currency_id' => (int) $row->currency_id, 'rate' => $row->rate, 'total' => (int) $row->total]);
    }

    /**
     * Incoming ledger lines of live (not soft-deleted) bookings, filtered on the business date.
     */
    private function ledgerBookings(?CarbonInterface $startDate, ?CarbonInterface $endDate, ?int $creatorId): Builder
    {
        return PaymentEntry::query()
            ->join('bookings as b', 'b.id', '=', 'payment_entries.payable_id')
            ->where('payment_entries.payable_type', PaymentEntry::TYPE_BOOKING)
            ->where('payment_entries.direction', 'in')
            ->whereNull('b.deleted_at')
            ->when($creatorId, fn ($q) => $q->where('b.created_by', $creatorId))
            ->when($startDate, fn ($q) => $q->where('b.purchased_at', '>=', Carbon::instance($startDate)->utc()))
            ->when($endDate, fn ($q) => $q->where('b.purchased_at', '<=', Carbon::instance($endDate)->utc()));
    }

    public function getTotalCount(?CarbonInterface $startDate = null, ?CarbonInterface $endDate = null, ?int $creatorId = null): int
    {
        return (int) Booking::query()
            ->when($creatorId, fn ($q) => $q->where('created_by', $creatorId))
            ->when($startDate, fn ($q) => $q->where('purchased_at', '>=', Carbon::instance($startDate)->utc()))
            ->when($endDate, fn ($q) => $q->where('purchased_at', '<=', Carbon::instance($endDate)->utc()))
            ->count();
    }

    public function userHasActiveCreditBooking(int $userId): bool
    {
        return Booking::where('user_id', $userId)
            ->where('status', BookingStatusEnum::ACTIVE)
            ->where('remaining_credits', '>', 0)
            ->exists();
    }

    public function countActive(): int
    {
        return Booking::where('status', BookingStatusEnum::ACTIVE)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->count();
    }

    public function sumTotalCredits(): int
    {
        return (int) Booking::sum(DB::raw('total_credits - released_credits'));
    }

    public function sumUsedCredits(): int
    {
        return (int) Booking::sum(DB::raw('GREATEST(0, total_credits - remaining_credits - released_credits)'));
    }

    public function getRevenueByPackage(): Collection
    {
        return PaymentEntry::query()
            ->join('bookings as b', 'b.id', '=', 'payment_entries.payable_id')
            ->where('payment_entries.payable_type', PaymentEntry::TYPE_BOOKING)
            ->where('payment_entries.direction', 'in')
            ->whereNull('b.deleted_at')
            ->selectRaw('b.package_id as package_id, payment_entries.currency_id as currency_id, COUNT(DISTINCT b.id) as bookings_count, SUM(payment_entries.amount) as total_revenue')
            ->groupBy('b.package_id', 'payment_entries.currency_id')
            ->get()
            ->map(function ($item) {
                $package = Package::withTrashed()->find($item->package_id);

                return (object) [
                    'package_name' => $package?->getTranslation('name', app()->getLocale()) ?? 'Deleted Package',
                    'currency_id' => (int) $item->currency_id,
                    'revenue' => (int) ($item->total_revenue ?? 0),
                    'bookings_count' => (int) $item->bookings_count,
                ];
            });
    }

    public function find(int $id, bool $lockForUpdate = false, array $relations = []): ?Booking
    {
        $query = Booking::query();

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        if (! empty($relations)) {
            $query->with($relations);
        }

        return $query->find($id);
    }

    public function findByUser(int $userId, int $id, array $relations = []): ?Booking
    {
        $query = Booking::query()->where('user_id', $userId);

        if (! empty($relations)) {
            $query->with($relations);
        }

        return $query->find($id);
    }

    public function listUserBookings(int $userId, array $filters = []): LengthAwarePaginator
    {
        return Booking::query()
            ->where('user_id', $userId)
            ->with(['package'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest()
            ->paginate($filters['per_page'] ?? 20);
    }

    public function decrementCredits(int $id): void
    {
        Booking::query()
            ->where('id', $id)
            ->decrement('remaining_credits');
    }

    public function refundCredit(int $id): void
    {
        Booking::query()
            ->where('id', $id)
            ->increment('remaining_credits');
    }

    public function findActiveWithCreditsForUser(int $userId): ?Booking
    {
        return Booking::where('user_id', $userId)
            ->where('status', BookingStatusEnum::ACTIVE)
            ->where('remaining_credits', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->lockForUpdate()
            ->first();
    }

    public function create(array $data): Booking
    {
        return Booking::create($data);
    }

    public function findBlockingActiveBooking(int $userId, bool $lock = false): ?Booking
    {
        return Booking::query()
            ->with('package')
            ->where('user_id', $userId)
            ->where('status', BookingStatusEnum::ACTIVE)
            ->where('remaining_credits', '>', 0)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();
    }

    public function expireStaleActiveBookings(int $userId): int
    {
        return Booking::query()
            ->where('user_id', $userId)
            ->where('status', BookingStatusEnum::ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->update(['status' => BookingStatusEnum::EXPIRED->value]);
    }

    public function updateStatus(int $id, BookingStatusEnum $status): void
    {
        Booking::where('id', $id)->update(['status' => $status]);
    }

    public function expire(int $id): void
    {
        Booking::where('id', $id)->update([
            'status' => BookingStatusEnum::EXPIRED->value,
            'expires_at' => now(),
        ]);
    }

    public function cancel(int $id): void
    {
        $booking = Booking::findOrFail($id);
        $booking->update([
            'status' => BookingStatusEnum::CANCELLED->value,
            'released_credits' => $booking->released_credits + $booking->remaining_credits,
            'remaining_credits' => 0,
        ]);
    }

    public function updateRemainingCredits(int $id, int $remaining): void
    {
        Booking::where('id', $id)->update(['remaining_credits' => $remaining]);
    }

    public function getTotalRevenueByCurrency(
        int $currencyId,
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
    ): int {
        return (int) $this->ledgerBookings($startDate, $endDate, null)
            ->where('payment_entries.currency_id', $currencyId)
            ->sum('payment_entries.amount');
    }
}
