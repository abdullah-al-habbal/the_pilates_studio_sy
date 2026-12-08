<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\DTOs\Finance\PaymentLineDTO;
use App\DTOs\Finance\RefundRequestDTO;
use App\Enums\Finance\RefundTargetKindEnum;
use App\Exceptions\FinancialRuleException;
use App\Handlers\Admin\Operations\ProcessBookingRefundHandler;
use App\Http\Requests\Admin\Operations\ProcessBookingRefundRequest;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class ProcessBookingRefundAction
{
    use ApiResponseTrait;

    public function __construct(
        private ProcessBookingRefundHandler $handler,
    ) {}

    public function __invoke(ProcessBookingRefundRequest $request, int $bookingId): JsonResponse
    {
        if (! Gate::allows('finance.refund')) {
            return $this->forbidden('Only main admin can process refunds.');
        }

        try {
            $amount = $request->input('amount') !== null ? (int) $request->input('amount') : null;

            $dto = null;

            if ($request->has('lines') || $request->has('target') || $request->header('Idempotency-Key') || $request->has('close_booking')) {
                $dto = new RefundRequestDTO(
                    targetKind: $request->filled('target.kind') ? RefundTargetKindEnum::from((string) $request->input('target.kind')) : null,
                    targetAmount: $request->filled('target.amount') ? (int) $request->input('target.amount') : null,
                    lines: $request->has('lines') ? PaymentLineDTO::listFrom((array) $request->input('lines')) : null,
                    reason: $request->filled('reason') ? (string) $request->input('reason') : null,
                    ratesToken: $request->filled('rates_token') ? (string) $request->input('rates_token') : null,
                    purchaseKey: $request->header('Idempotency-Key') ?: null,
                    legacyAmount: $amount,
                    closeBooking: $request->boolean('close_booking', true),
                );
            }

            $refund = $this->handler->handle($bookingId, $amount, $dto);

            return $this->success(
                data: $refund,
                message: 'Refund processed successfully.',
            );
        } catch (FinancialRuleException $e) {
            return $this->unprocessable($e->getMessage(), ['payments' => [$e->getMessage()], ...$e->context], $e->errorCode);
        } catch (ValidationException $e) {
            return $this->validationError($e->errors());
        } catch (ModelNotFoundException) {
            return $this->notFound('Refund target not found.');
        } catch (\Throwable $e) {
            Log::error('Operations - ProcessBookingRefund failed: ' . $e->getMessage(), [
                'exception' => $e,
                'booking_id' => $bookingId,
            ]);

            return $this->error(message: 'Failed to process refund.');
        }
    }
}
