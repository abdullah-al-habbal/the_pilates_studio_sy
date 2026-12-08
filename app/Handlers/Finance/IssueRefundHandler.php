<?php

declare(strict_types=1);

namespace App\Handlers\Finance;

use App\DTOs\Finance\PaymentLineDTO;
use App\DTOs\Finance\RefundRequestDTO;
use App\Enums\Finance\RefundTargetKindEnum;
use App\Models\Booking;
use App\Models\MerchandiseOrder;
use App\Models\Refund;
use App\Models\User;
use App\Services\Finance\Payments\RefundPaymentService;
use App\Support\Finance\IdempotentWrite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Issues a refund for a booking or merchandise order through the shared refund engine:
 * remaining refundable value cap, exact multi-currency payout, append-only ledger lines.
 */
class IssueRefundHandler
{
    public function __construct(private readonly RefundPaymentService $refundPayments) {}

    /**
     * @param array{
     *   user_id: int,
     *   refundable_type: 'bookings'|'merchandise_orders',
     *   refundable_id: int,
     *   amount?: int|null,
     *   lines?: list<array<string, mixed>>|null,
     *   target_kind?: string|null,
     *   target_amount?: int|null,
     *   reason?: ?string,
     *   refunded_by: int,
     *   rates_token?: ?string,
     *   purchase_key?: ?string
     * } $data
     */
    public function handle(array $data): Refund
    {
        $key = $data['purchase_key'] ?? null;

        return IdempotentWrite::run(
            $key,
            fn (): Refund => $this->process($data),
            fn (): ?Refund => $this->refundPayments->findByKey($key),
            fn (Refund $r): bool => (int) $r->refundable_id === (int) $data['refundable_id']
                && $r->refundable_type === $data['refundable_type'] || Str::snake(class_basename((string) $r->refundable_type)) . 's' === $data['refundable_type'],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function process(array $data): Refund
    {
        return DB::transaction(function () use ($data): Refund {
            $refundable = $this->resolveRefundable($data['refundable_type'], (int) $data['refundable_id']);
            $owner = $refundable instanceof Booking ? $refundable->user_id : $refundable->customer_id;

            if ($owner !== $data['user_id']) {
                throw new InvalidArgumentException('Refundable item does not belong to specified user.');
            }

            $actor = User::findOrFail($data['refunded_by']);

            $request = new RefundRequestDTO(
                targetKind: isset($data['target_kind']) ? RefundTargetKindEnum::from($data['target_kind']) : null,
                targetAmount: $data['target_amount'] ?? null,
                lines: PaymentLineDTO::listFrom($data['lines'] ?? null),
                reason: $data['reason'] ?? null,
                ratesToken: $data['rates_token'] ?? null,
                purchaseKey: $data['purchase_key'] ?? null,
                legacyAmount: isset($data['amount']) ? (int) $data['amount'] : null,
            );

            $refund = $this->refundPayments->refund($refundable, $request, $actor, now(), $refundable instanceof Booking ? $refundable : null);

            Log::info('Refund issued', [
                'refund_id' => $refund->id,
                'refundable' => [$data['refundable_type'], $refundable->getKey()],
                'actor_id' => $actor->id,
                'amount' => $refund->amount,
                'currency_id' => $refund->currency_id,
            ]);

            return $refund;
        });
    }

    protected function resolveRefundable(string $type, int $id): Model
    {
        return match ($type) {
            'bookings' => Booking::query()->lockForUpdate()->findOrFail($id),
            'merchandise_orders' => MerchandiseOrder::query()->lockForUpdate()->findOrFail($id),
            default => throw new InvalidArgumentException("Invalid refundable type: {$type}"),
        };
    }
}
