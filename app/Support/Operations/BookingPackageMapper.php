<?php

declare(strict_types=1);

namespace App\Support\Operations;

use App\Models\Booking;
use App\Models\PaymentEntry;
use App\Support\Finance\PaymentEntryPresenter;

final class BookingPackageMapper
{
    public static function toArray(?Booking $booking): ?array
    {
        if ($booking === null) {
            return null;
        }

        return [
            'id' => $booking->id,
            'name' => $booking->package?->getTranslation('name', app()->getLocale()),
            'total_credits' => $booking->total_credits,
            'remaining_credits' => $booking->remaining_credits,
            'status' => $booking->status->value ?? (string) $booking->status,
            'expires_at' => $booking->expires_at?->format('M d, Y'),
            'source_type' => $booking->source_type?->value ?? $booking->source_type,
            'remaining_days' => $booking->expires_at
                ? (int) now()->diffInDays($booking->expires_at, false)
                : null,
            'paid_amount' => $booking->paid_amount,
            'currency_id' => $booking->currency_id,
            'payments' => $payments = PaymentEntryPresenter::incomingFor($booking, PaymentEntry::TYPE_BOOKING),
            'price_base_amount' => $booking->price_base_amount,
            'payment_origin' => $booking->payment_origin,
            // Refundable when the ledger holds money for it (split payments leave paid_amount null).
            'has_recorded_payment' => $payments !== [] || $booking->paid_amount !== null,
        ];
    }
}
