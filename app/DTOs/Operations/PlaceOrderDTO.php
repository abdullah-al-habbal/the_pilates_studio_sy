<?php

declare(strict_types=1);

namespace App\DTOs\Operations;

use App\DTOs\Finance\PaymentLineDTO;
use Carbon\CarbonInterface;

final readonly class PlaceOrderDTO
{
    public function __construct(
        public int $customerId,
        public int $merchandiseId,
        public int $quantity,
        public ?int $currencyId,
        public ?int $createdBy = null,
        public ?CarbonInterface $orderedAt = null,
        /** @var list<PaymentLineDTO>|null */
        public ?array $payments = null,
        public ?string $ratesToken = null,
        public ?string $purchaseKey = null,
    ) {}
}
