<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\DTOs\Finance\RefundRequestDTO;
use App\Enums\BookingStatusEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\Refund;
use App\Models\User;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Services\Finance\Payments\RefundPaymentService;
use App\Services\Validation\RefundValidatorService;
use App\Support\Finance\IdempotentWrite;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class ProcessBookingRefundHandler
{
    public function __construct(
        private RefundValidatorService $refundValidator,
        private BookingEloquentRepository $bookingRepository,
        private RefundPaymentService $refundPayments,
    ) {}

    /**
     * @param  int|null  $amount  legacy single-currency amount (same currency, original rate); ignored when $request carries lines
     */
    public function handle(int $bookingId, ?int $amount, ?RefundRequestDTO $request = null): Refund
    {
        $explicit = $request !== null && ($request->lines !== null || $request->targetKind !== null);

        if ($explicit && ! config('payments.split_enabled')) {
            throw new FinancialRuleException(FinancialRuleException::LINES_NOT_ALLOWED, 'Multi-currency refunds are not enabled.');
        }

        $key = $request?->purchaseKey;

        return IdempotentWrite::run(
            $key,
            fn (): Refund => $this->process($bookingId, $amount, $request),
            fn (): ?Refund => $this->refundPayments->findByKey($key),
            fn (Refund $r): bool => (int) $r->refundable_id === $bookingId,
        );
    }

    private function process(int $bookingId, ?int $amount, ?RefundRequestDTO $request): Refund
    {
        return DB::transaction(function () use ($bookingId, $amount, $request): Refund {
            $booking = $this->bookingRepository->find($bookingId, lockForUpdate: true);

            if (! $booking) {
                throw new ModelNotFoundException('Booking not found.');
            }

            $this->refundValidator->assertBookingEligible($booking);

            /** @var User $actor */
            $actor = Auth::user();
            $request ??= new RefundRequestDTO(legacyAmount: $amount);
            $before = $booking->only(['status', 'remaining_credits', 'released_credits']);

            $refund = $this->refundPayments->refund($booking, $request, $actor, now(), $booking);

            // A refund closes the booking when the admin asks for it or when no refundable value is
            // left. Otherwise it is a partial money refund and the booking keeps its credits and status.
            $context = $this->refundPayments->context($booking);
            $exhausted = ! $context->incomplete && $context->valueRemaining !== null && ! $context->valueRemaining->isPositive();
            $close = $request->closeBooking || $exhausted;

            if ($close) {
                $booking->update([
                    'status' => BookingStatusEnum::CANCELLED,
                    'released_credits' => $booking->released_credits + $booking->remaining_credits,
                    'remaining_credits' => 0,
                ]);
            }

            $refund->forceFill(['closed_booking' => $close])->save();

            Log::info('Booking refund processed', [
                'booking_id' => $booking->id,
                'refund_id' => $refund->id,
                'actor_id' => $actor->id,
                'closed_booking' => $close,
                'amount' => $refund->amount,
                'currency_id' => $refund->currency_id,
                'booking_before' => $before,
                'booking_after' => $booking->fresh()->only(['status', 'remaining_credits', 'released_credits']),
            ]);

            return $refund;
        });
    }
}
