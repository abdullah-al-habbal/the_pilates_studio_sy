<?php

declare(strict_types=1);

namespace App\Services\Merchandise;

use App\DTOs\Operations\PlaceOrderDTO;
use App\Exceptions\FinancialRuleException;
use App\Models\CenterMerchandise;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Repositories\Eloquent\MerchandiseOrder\MerchandiseOrderEloquentRepository;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Support\Finance\IdempotentWrite;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchandiseOrderService
{
    public function __construct(
        private readonly MerchandiseOrderEloquentRepository $orderRepo,
        private readonly PricingService $pricingService,
        private readonly PurchasePaymentService $purchasePayments,
    ) {}

    public function placeOrder(PlaceOrderDTO $dto): MerchandiseOrder
    {
        return IdempotentWrite::run(
            $dto->purchaseKey,
            fn (): MerchandiseOrder => $this->createOrder($dto),
            fn (): ?MerchandiseOrder => MerchandiseOrder::query()->where('purchase_idempotency_key', $dto->purchaseKey)->first(),
            fn (MerchandiseOrder $o): bool => (int) $o->created_by === (int) $dto->createdBy
                && (int) $o->merchandise_id === (int) $dto->merchandiseId,
        );
    }

    private function createOrder(PlaceOrderDTO $dto): MerchandiseOrder
    {
        $split = (bool) config('payments.split_enabled');

        if ($dto->payments !== null && ! $split) {
            throw new FinancialRuleException(FinancialRuleException::LINES_NOT_ALLOWED, 'Split payments are not enabled.');
        }

        return DB::transaction(function () use ($dto, $split): MerchandiseOrder {
            /** @var CenterMerchandise $item */
            $item = CenterMerchandise::lockForUpdate()->findOrFail($dto->merchandiseId);

            if ($item->stock_quantity < $dto->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => "Insufficient stock. Available: {$item->stock_quantity}.",
                ]);
            }

            $basePrice = $this->pricingService->getBasePrice($item);

            if ($basePrice === null) {
                throw ValidationException::withMessages([
                    'merchandise_id' => 'No base price defined for this item.',
                ]);
            }

            $priceBase = $basePrice * $dto->quantity;
            $actor = $dto->createdBy !== null ? User::find($dto->createdBy) : null;
            $orderedAt = $dto->orderedAt ?? now();

            if (! $split) {
                $currencyId = (int) $dto->currencyId;
                $paidAmount = $this->pricingService->calculateAmount($priceBase, $currencyId);

                $order = MerchandiseOrder::create([
                    'merchandise_id' => $dto->merchandiseId,
                    'customer_id' => $dto->customerId,
                    'created_by' => $dto->createdBy,
                    'quantity' => $dto->quantity,
                    'ordered_at' => $orderedAt,
                    'currency_id' => $currencyId,
                    'paid_amount' => $paidAmount,
                    'exchange_rate_snapshot' => $this->pricingService->getExchangeRateForSnapshot($currencyId),
                ]);

                $this->purchasePayments->recordUnvalidatedSingleLine(
                    $order,
                    PaymentEntry::TYPE_MERCHANDISE_ORDER,
                    $priceBase,
                    $currencyId,
                    $paidAmount,
                    $actor,
                    $orderedAt,
                    $dto->purchaseKey,
                );
            } else {
                // Payment fields are stamped by the payment service from the validated lines.
                $order = MerchandiseOrder::create([
                    'merchandise_id' => $dto->merchandiseId,
                    'customer_id' => $dto->customerId,
                    'created_by' => $dto->createdBy,
                    'quantity' => $dto->quantity,
                    'ordered_at' => $orderedAt,
                ]);

                if ($dto->payments !== null) {
                    $this->purchasePayments->record(
                        $order,
                        PaymentEntry::TYPE_MERCHANDISE_ORDER,
                        $priceBase,
                        $dto->payments,
                        $actor,
                        $orderedAt,
                        $dto->ratesToken,
                        $dto->purchaseKey,
                    );
                } else {
                    $this->purchasePayments->recordSingleCurrency(
                        $order,
                        PaymentEntry::TYPE_MERCHANDISE_ORDER,
                        $priceBase,
                        (int) $dto->currencyId,
                        $actor,
                        $orderedAt,
                        $dto->purchaseKey,
                    );
                }
            }

            $item->decrement('stock_quantity', $dto->quantity);

            return $order;
        });
    }

    public function deleteOrder(int $orderId): void
    {
        DB::transaction(function () use ($orderId) {
            $this->orderRepo->findOrFail($orderId);
            $this->orderRepo->delete($orderId);
        });
    }
}
