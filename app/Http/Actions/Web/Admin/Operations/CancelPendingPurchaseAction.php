<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Handlers\Admin\Operations\CancelPendingPurchaseHandler;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class CancelPendingPurchaseAction
{
    use ApiResponseTrait;

    public function __construct(
        private CancelPendingPurchaseHandler $handler,
    ) {}

    public function __invoke(Request $request, int $bookingId): JsonResponse
    {
        try {
            $this->handler->handle($bookingId, $request->user());

            return $this->success(data: null, message: 'Pending purchase cancelled.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Operations - CancelPendingPurchase failed: ' . $e->getMessage(), [
                'exception' => $e,
                'booking_id' => $bookingId,
            ]);

            return $this->unprocessable($e->getMessage());
        }
    }
}
