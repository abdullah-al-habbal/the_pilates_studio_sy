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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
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
     *   rates_token?: ?string
     * } $data
     */
    public function handle(array $data): Refund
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
                legacyAmount: isset($data['amount']) ? (int) $data['amount'] : null,
            );

            return $this->refundPayments->refund($refundable, $request, $actor, now(), $refundable instanceof Booking ? $refundable : null);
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
