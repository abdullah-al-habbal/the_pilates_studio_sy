<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\DTOs\Finance\PaymentLineDTO;
use App\DTOs\Operations\WalkInOrderDTO;
use App\Exceptions\FinancialRuleException;
use App\Handlers\Admin\Operations\StoreWalkInOrderHandler;
use App\Http\Requests\Admin\Operations\StoreWalkInOrderRequest;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class StoreWalkInOrderAction
{
    use ApiResponseTrait;

    public function __construct(
        private StoreWalkInOrderHandler $handler,
    ) {}

    public function __invoke(StoreWalkInOrderRequest $request): JsonResponse
    {
        try {
            $dto = new WalkInOrderDTO(
                merchandiseId: (int) $request->merchandise_id,
                quantity: (int) $request->quantity,
                currencyId: $request->filled('currency_id') ? (int) $request->currency_id : null,
                fullname: $request->fullname,
                phoneNumber: $request->phone_number,
                email: $request->email,
                createdBy: $request->user()?->id,
                payments: $request->has('payments') ? PaymentLineDTO::listFrom((array) $request->input('payments')) : null,
                ratesToken: $request->filled('rates_token') ? (string) $request->input('rates_token') : null,
                purchaseKey: $request->header('Idempotency-Key') ?: null,
            );

            $order = $this->handler->handle($dto);

            return $this->created(
                data: $order,
                message: 'Walk-in sale recorded successfully.',
            );
        } catch (ValidationException $e) {
            return $this->validationError($e->errors());
        } catch (FinancialRuleException $e) {
            return $this->unprocessable($e->getMessage(), ['payments' => [$e->getMessage()], ...$e->context], $e->errorCode);
        } catch (\Throwable $e) {
            Log::error('Operations - StoreWalkInOrder failed: ' . $e->getMessage(), [
                'exception' => $e,
                'merchandise_id' => $request->merchandise_id,
                'phone_number' => $request->phone_number,
            ]);

            return $this->unprocessable($e->getMessage());
        }
    }
}
