<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Exceptions\FinancialRuleException;
use App\Handlers\Finance\IssueRefundHandler;
use App\Http\Requests\Admin\Operations\ProcessBookingRefundRequest;
use App\Models\MerchandiseOrder;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Money refund for a store order (partial allowed, multi-currency). Stock is not touched:
 * a refund of money does not imply the goods came back.
 */
final readonly class ProcessMerchandiseRefundAction
{
    use ApiResponseTrait;

    public function __construct(private IssueRefundHandler $handler) {}

    public function __invoke(ProcessBookingRefundRequest $request, int $orderId): JsonResponse
    {
        $actor = Auth::user();

        if (! Gate::allows('finance.refund')) {
            return $this->forbidden('Only main admin can process refunds.');
        }

        $explicit = $request->has('lines') || $request->has('target');

        if ($explicit && ! config('payments.split_enabled')) {
            return $this->unprocessable('Multi-currency refunds are not enabled.', null, FinancialRuleException::LINES_NOT_ALLOWED);
        }

        try {
            $order = MerchandiseOrder::query()->findOrFail($orderId);

            $refund = $this->handler->handle([
                'user_id' => $order->customer_id,
                'refundable_type' => 'merchandise_orders',
                'refundable_id' => $order->id,
                'amount' => $request->filled('amount') ? (int) $request->input('amount') : null,
                'lines' => $request->has('lines') ? (array) $request->input('lines') : null,
                'target_kind' => $request->input('target.kind'),
                'target_amount' => $request->filled('target.amount') ? (int) $request->input('target.amount') : null,
                'reason' => $request->input('reason'),
                'refunded_by' => $actor->id,
                'rates_token' => $request->input('rates_token'),
                'purchase_key' => $request->header('Idempotency-Key') ?: null,
            ]);

            return $this->success(data: $refund, message: 'Refund processed successfully.');
        } catch (FinancialRuleException $e) {
            return $this->unprocessable($e->getMessage(), ['payments' => [$e->getMessage()], ...$e->context], $e->errorCode);
        } catch (ValidationException $e) {
            return $this->validationError($e->errors());
        } catch (ModelNotFoundException) {
            return $this->notFound('Refund target not found.');
        } catch (\Throwable $e) {
            Log::error('Operations - ProcessMerchandiseRefund failed: ' . $e->getMessage(), [
                'exception' => $e,
                'order_id' => $orderId,
            ]);

            return $this->error(message: 'Failed to process refund.');
        }
    }
}
