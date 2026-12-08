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
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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

        return DB::transaction(function () use ($bookingId, $amount, $request): Refund {
            $booking = $this->bookingRepository->find($bookingId, lockForUpdate: true);

            if (! $booking) {
                throw new ModelNotFoundException('Booking not found.');
            }

            $this->refundValidator->assertBookingEligible($booking);

            /** @var User $actor */
            $actor = Auth::user();

            $refund = $this->refundPayments->refund(
                $booking,
                $request ?? new RefundRequestDTO(legacyAmount: $amount),
                $actor,
                now(),
                $booking,
            );

            $booking->update([
                'status' => BookingStatusEnum::CANCELLED,
                'remaining_credits' => 0,
            ]);

            return $refund;
        });
    }
}
