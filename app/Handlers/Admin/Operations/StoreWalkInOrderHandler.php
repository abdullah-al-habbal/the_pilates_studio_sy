<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\DTOs\Operations\PlaceOrderDTO;
use App\DTOs\Operations\WalkInOrderDTO;
use App\Models\MerchandiseOrder;
use App\Services\BookingSession\BookingSessionService;
use App\Services\Merchandise\MerchandiseOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class StoreWalkInOrderHandler
{
    public function __construct(
        private BookingSessionService $bookingSessionService,
        private MerchandiseOrderService $orderService,
    ) {}

    public function handle(WalkInOrderDTO $dto): MerchandiseOrder
    {
        // A replay must not create a second walk-in user (or trip the unique phone) before the order
        // service gets to recognise the key.
        if ($dto->purchaseKey !== null && $dto->purchaseKey !== '') {
            $existing = MerchandiseOrder::query()->where('purchase_idempotency_key', $dto->purchaseKey)->first();

            if ($existing !== null) {
                if ((int) $existing->created_by !== (int) $dto->createdBy || (int) $existing->merchandise_id !== (int) $dto->merchandiseId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This idempotency key was already used for a different request.']);
                }

                return $existing;
            }
        }

        return DB::transaction(function () use ($dto): MerchandiseOrder {
            $user = $this->bookingSessionService->createWalkInUser([
                'fullname' => $dto->fullname,
                'phone_number' => $dto->phoneNumber,
                'email' => $dto->email,
                'password' => Str::random(32),
            ]);

            return $this->orderService->placeOrder(new PlaceOrderDTO(
                customerId: $user->id,
                merchandiseId: $dto->merchandiseId,
                quantity: $dto->quantity,
                currencyId: $dto->currencyId,
                createdBy: $dto->createdBy,
                payments: $dto->payments,
                ratesToken: $dto->ratesToken,
                purchaseKey: $dto->purchaseKey,
            ));
        });
    }
}
