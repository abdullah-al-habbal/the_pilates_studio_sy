<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Enums\ClubExpenseStatusEnum;
use App\Models\ClubExpense;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final readonly class ApproveExpenseHandler
{
    public function handle(int $expenseId, int $approvedBy): ClubExpense
    {
        return DB::transaction(function () use ($expenseId, $approvedBy): ClubExpense {
            $expense = ClubExpense::query()->lockForUpdate()->findOrFail($expenseId);

            if ($expense->status !== ClubExpenseStatusEnum::PENDING) {
                throw ValidationException::withMessages([
                    'expense' => "Only a pending expense can be approved (current: {$expense->status->value}).",
                ]);
            }

            $expense->update([
                'status' => ClubExpenseStatusEnum::APPROVED,
                'approved_by' => $approvedBy,
                'approved_at' => Carbon::now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            Log::info('Expense approved', ['expense_id' => $expense->id, 'from' => 'pending', 'to' => 'approved', 'by' => $approvedBy]);

            return $expense->fresh();
        });
    }
}
