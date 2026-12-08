<?php

declare(strict_types=1);

namespace App\DTOs\Finance;

use App\Enums\Finance\RefundTargetKindEnum;

final readonly class RefundRequestDTO
{
    /**
     * @param  list<PaymentLineDTO>|null  $lines  payout lines; null = old single-amount request
     */
    public function __construct(
        public ?RefundTargetKindEnum $targetKind = null,
        public ?int $targetAmount = null,
        /** @var list<PaymentLineDTO>|null */
        public ?array $lines = null,
        public ?string $reason = null,
        public ?string $ratesToken = null,
        public ?string $purchaseKey = null,
        public ?int $legacyAmount = null,
        /** Booking refunds: cancel the booking and release unused credits. Also happens when nothing refundable is left. */
        public bool $closeBooking = true,
    ) {}
}
