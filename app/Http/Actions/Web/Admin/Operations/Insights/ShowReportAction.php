<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Insights;

use App\Services\Reports\BusinessReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ShowReportAction
{
    public function __invoke(Request $request, BusinessReportService $reports): View
    {
        $input = $request->validate([
            'period' => ['required', Rule::in(BusinessReportService::PERIODS)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currencies' => ['nullable', 'array'],
            'currencies.*' => ['string', 'exists:currencies,code'],
            'convert' => ['nullable', 'boolean'],
        ]);

        $range = $reports->range($input);

        return view('admin.operations.insights.report', [
            'report' => $range === null ? null : $reports->build($range, $input['currencies'] ?? [], $request->boolean('convert')),
        ]);
    }
}
