<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Insights;

use App\Services\Dashboard\OverviewService;
use Illuminate\Contracts\View\View;

final class ShowOverviewAction
{
    public function __invoke(OverviewService $overview): View
    {
        return view('admin.operations.insights.overview', $overview->build());
    }
}
