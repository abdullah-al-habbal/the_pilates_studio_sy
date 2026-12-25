<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations;

use App\Enums\BookingStatusEnum;
use App\Models\PaymentEntry;
use App\Support\Finance\PaymentEntryPresenter;
use App\Support\Operations\BookingPackageMapper;
use App\Support\Operations\ClientDisplayStatusResolver;
use App\Support\Time\StudioTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $pending = $this->bookings()
            ->with('package')
            ->where('status', BookingStatusEnum::PENDING_PAYMENT->value)
            ->latest('id')
            ->first();

        return [
            'id' => $this->id,
            'fullname' => $this->fullname,
            'phone_number' => $this->phone_number,
            'email' => $this->email,
            'member_since' => $this->created_at === null ? null : StudioTime::local($this->created_at)->toDateString(),
            'is_active' => $this->isActive(),
            'status' => ClientDisplayStatusResolver::resolve($this->resource),
            'active_package' => BookingPackageMapper::toArray($this->activeCreditBooking),
            'frozen_package' => BookingPackageMapper::toArray($this->frozenCreditBooking),
            'blocking_package' => BookingPackageMapper::toArray($this->blockingActiveBooking),
            // A mobile purchase request waiting for staff to record the money (no credits, no revenue yet).
            'pending_package' => $pending === null ? null : [
                'id' => $pending->id,
                'package_id' => $pending->package_id,
                'name' => $pending->package?->getTranslation('name', app()->getLocale()),
                'price_base_amount' => $pending->price_base_amount,
                'requested_at' => $pending->purchased_at === null ? null : StudioTime::local($pending->purchased_at)->format('Y-m-d\TH:i'),
            ],
            // Drives the Client Workspace "Waitlists" button: shown only when the client is waiting or has an offer.
            'live_waitlist_count' => $this->waitlistEntries()->live()->count(),
            'activity_snapshot' => [
                'total_sessions_attended' => $this->bookingSessions()->attended()->count(),
                'total_sessions_cancelled' => $this->bookingSessions()
                    ->where('booking_sessions.status', 'cancelled')
                    ->count(),
            ],
            // The lists hold the newest; these say how many there are.
            'packages_count' => $this->bookings()->count(),
            'store_purchases_count' => $this->merchandiseOrders()->count(),
            'packages' => ClientBookingHistoryResource::collection(
                $this->bookings()
                    ->with('package')
                    ->withCount('bookingSessions')
                    ->latest('id')
                    ->limit(10)
                    ->get(),
            )->resolve(),
            'store_purchases' => $this->merchandiseOrders()
                ->with('merchandise')
                ->latest()
                ->limit(5)
                ->get()
                ->map(fn ($order) => [
                    'id' => $order->id,
                    'item_name' => $order->merchandise?->getTranslation('name', app()->getLocale())
                        ?? $this->snapshotName($order->merchandise_name_snapshot),
                    'quantity' => $order->quantity,
                    'total_price' => $order->paid_amount,
                    'currency_id' => $order->currency_id,
                    'payments' => PaymentEntryPresenter::incomingFor($order, PaymentEntry::TYPE_MERCHANDISE_ORDER),
                    'price_base_amount' => $order->price_base_amount,
                    'ordered_at' => $order->ordered_at === null ? null : StudioTime::local($order->ordered_at)->toDateString(),
                ]),
        ];
    }

    private function snapshotName(?array $snapshot): ?string
    {
        if (empty($snapshot)) {
            return null;
        }

        return $snapshot[app()->getLocale()] ?? array_values($snapshot)[0] ?? null;
    }
}
