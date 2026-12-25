<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Handlers\Admin\Operations\GetPendingExpensesHandler;
use App\Http\Requests\Admin\Operations\ListPendingExpensesRequest;
use App\Models\ClubExpense;
use App\Services\Log\LoggingService;
use App\Support\Finance\PaymentEntryPresenter;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

/**
 * Pending expenses for the main admin's approvals tab.
 *
 * The money of an expense lives in its ledger lines (`payments`, one per currency). Expenses recorded
 * since the payment ledger have no `currency_id` / `amount` on the row; older single-currency rows
 * still do, so those fields stay in the response (null when absent).
 */
final readonly class GetPendingExpensesAction
{
    use ApiResponseTrait;

    public function __construct(private GetPendingExpensesHandler $handler, private LoggingService $logger) {}

    public function __invoke(ListPendingExpensesRequest $request): JsonResponse
    {
        try {
            $page = $this->handler->handle($request->search(), $request->page(), $request->perPage());
            $expenses = collect($page->items())
                ->map(fn (ClubExpense $e): array => [
                    'id' => $e->id,
                    'category_name' => $e->category?->name,
                    'payments' => PaymentEntryPresenter::lines($e->paymentEntries),
                    'amount' => $e->amount,
                    'currency_code' => $e->currency?->code,
                    'currency_symbol' => $e->currency?->symbol,
                    'currency_decimals' => $e->currency?->decimal_places,
                    'recorded_by_name' => $e->recordedBy?->fullname,
                    'recorded_by_id' => $e->recorded_by,
                    'expense_date' => $e->expense_date?->toDateString(),
                    'notes' => $e->notes,
                    'created_at' => $e->created_at?->toDateTimeString(),
                ]);

            return $this->success(data: $expenses->all(), meta: ['pagination' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'total_pages' => $page->lastPage(),
            ]]);
        } catch (\Throwable $e) {
            $this->logger->error('Operations - GetPendingExpenses failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: 'Failed to load pending expenses.');
        }
    }
}
