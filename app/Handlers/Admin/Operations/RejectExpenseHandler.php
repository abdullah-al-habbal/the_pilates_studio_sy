<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Enums\ClubExpenseStatusEnum;
use App\Models\ClubExpense;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class RejectExpenseHandler
{
    public function handle(int $expenseId, int $rejectedBy, string $reason): ClubExpense
    {
        return DB::transaction(function () use ($expenseId, $rejectedBy, $reason): ClubExpense {
            $expense = ClubExpense::query()->lockForUpdate()->findOrFail($expenseId);

            if ($expense->status !== ClubExpenseStatusEnum::PENDING) {
                throw ValidationException::withMessages([
                    'expense' => "Only a pending expense can be rejected (current: {$expense->status->value}).",
                ]);
            }

            $expense->update([
                'status' => ClubExpenseStatusEnum::REJECTED,
                'rejected_by' => $rejectedBy,
                'rejected_at' => Carbon::now(),
                'rejection_reason' => $reason,
                'approved_by' => null,
                'approved_at' => null,
            ]);

            Log::info('Expense rejected', ['expense_id' => $expense->id, 'from' => 'pending', 'to' => 'rejected', 'by' => $rejectedBy]);

            return $expense->fresh();
        });
    }
}
