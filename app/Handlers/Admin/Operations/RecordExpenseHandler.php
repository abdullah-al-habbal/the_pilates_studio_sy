<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\RecordExpenseCommand;
use App\DTOs\Finance\PaymentLineDTO;
use App\Enums\ClubExpenseStatusEnum;
use App\Exceptions\FinancialRuleException;
use App\Models\ClubExpense;
use App\Models\User;
use App\Repositories\Eloquent\ClubExpense\ClubExpenseEloquentRepository;
use App\Repositories\Eloquent\ClubExpenseCategory\ClubExpenseCategoryEloquentRepository;
use App\Services\Finance\Payments\ExpensePaymentService;
use App\Support\Finance\IdempotentWrite;
use App\Support\Time\StudioTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class RecordExpenseHandler
{
    public function __construct(
        private ClubExpenseEloquentRepository $repository,
        private ClubExpenseCategoryEloquentRepository $categoryRepository,
        private ExpensePaymentService $payments,
    ) {}

    public function handle(RecordExpenseCommand $command): ClubExpense
    {
        return IdempotentWrite::run(
            $command->purchaseKey,
            fn (): ClubExpense => $this->record($command),
            fn (): ?ClubExpense => ClubExpense::query()->where('purchase_idempotency_key', $command->purchaseKey)->first(),
            fn (ClubExpense $e): bool => (int) $e->recorded_by === $command->recordedBy,
        );
    }

    private function record(RecordExpenseCommand $command): ClubExpense
    {
        return DB::transaction(function () use ($command) {
            $category = $this->categoryRepository->firstOrCreateByName($command->categoryName);

            $data = [
                'category_id' => $category->id,
                'notes' => $command->notes,
                'recorded_by' => $command->recordedBy,
                'expense_date' => ($command->expenseDate?->toDateString() ?? StudioTime::now()->toDateString()),
            ];

            $recorder = User::find($command->recordedBy);

            if ($recorder?->isMainAdmin()) {
                $data['status'] = ClubExpenseStatusEnum::APPROVED;
                $data['approved_by'] = $command->recordedBy;
                $data['approved_at'] = Carbon::now();
            }

            if ($command->payments !== null && ! config('payments.split_enabled')) {
                throw new FinancialRuleException(FinancialRuleException::LINES_NOT_ALLOWED, 'Split payments are not enabled.');
            }

            $expense = $this->repository->create($data);

            // Payout lines are written now: the money has already left. Legacy single-currency
            // requests become one line at the current rate.
            $lines = $command->payments ?? [new PaymentLineDTO((int) $command->currencyId, (int) $command->amount)];

            $this->payments->record(
                $expense,
                $lines,
                $recorder ?? User::findOrFail($command->recordedBy),
                Carbon::parse($data['expense_date'])->startOfDay(),
                $command->ratesToken,
                $command->purchaseKey,
            );

            return $expense->refresh();
        });
    }
}
