<?php

// filePath: routes/web/operations/finance.php

declare(strict_types=1);
use App\Http\Actions\Web\Admin\Operations\GetDailyBalanceAction;
use App\Http\Actions\Web\Admin\Operations\GetExchangeRateHistoryAction;
use App\Http\Actions\Web\Admin\Operations\GetExpenseBreakdownAction;
use App\Http\Actions\Web\Admin\Operations\GetExpenseCategoriesAction;
use App\Http\Actions\Web\Admin\Operations\GetPaymentRatesAction;
use App\Http\Actions\Web\Admin\Operations\GetRateAuditsAction;
use App\Http\Actions\Web\Admin\Operations\PreviewPaymentAction;
use App\Http\Actions\Web\Admin\Operations\RecordExpenseAction;
use App\Http\Actions\Web\Admin\Operations\UpdateExchangeRateAction;
use Illuminate\Support\Facades\Route;

Route::prefix('finance')->name('finance.')->group(function (): void {
    Route::get('/daily', GetDailyBalanceAction::class)->name('daily');
    Route::get('/rates', GetPaymentRatesAction::class)->name('rates');
    Route::get('/rates/history', GetExchangeRateHistoryAction::class)->name('rates.history');
    Route::put('/rates/{currency}', UpdateExchangeRateAction::class)->whereNumber('currency')->name('rates.update');
    Route::get('/rate-audits', GetRateAuditsAction::class)->name('rate-audits');
    Route::post('/payments/preview', PreviewPaymentAction::class)->name('payments.preview');
    Route::get('/categories', GetExpenseCategoriesAction::class)->name('categories');
    Route::get('/expenses/breakdown', GetExpenseBreakdownAction::class)->name('expenses.breakdown');
    Route::post('/expenses', RecordExpenseAction::class)->name('expenses');
});
