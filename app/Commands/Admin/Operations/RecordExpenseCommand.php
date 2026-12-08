<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations;

use App\DTOs\Finance\PaymentLineDTO;
use App\Http\Requests\Admin\Operations\RecordExpenseRequest;
use Carbon\Carbon;

final readonly class RecordExpenseCommand
{
    public function __construct(
        public string $categoryName,
        public ?int $currencyId,
        public ?int $amount,
        public int $recordedBy,
        public ?string $notes = null,
        public ?Carbon $expenseDate = null,
        /** @var list<PaymentLineDTO>|null */
        public ?array $payments = null,
        public ?string $ratesToken = null,
        public ?string $purchaseKey = null,
    ) {}

    public static function fromRequest(RecordExpenseRequest $request, int $recordedBy): self
    {
        return new self(
            categoryName: $request->category_name,
            currencyId: $request->filled('currency_id') ? (int) $request->currency_id : null,
            amount: $request->filled('amount') ? (int) $request->amount : null,
            recordedBy: $recordedBy,
            notes: $request->notes,
            expenseDate: $request->date ? Carbon::parse($request->date) : null,
            payments: $request->has('payments') ? PaymentLineDTO::listFrom((array) $request->input('payments')) : null,
            ratesToken: $request->filled('rates_token') ? (string) $request->input('rates_token') : null,
            purchaseKey: $request->header('Idempotency-Key') ?: null,
        );
    }
}
