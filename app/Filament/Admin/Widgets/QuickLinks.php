<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The dashboard only points at where the work happens. */
final class QuickLinks extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return [
            Stat::make(__('dashboard.navigation.scheduler'), '')
                ->description(__('dashboard.widgets.stats_overview.scheduler_description'))
                ->url('/admin/scheduler'),
            Stat::make(__('dashboard.navigation.groups.operations'), '')
                ->description(__('dashboard.widgets.stats_overview.operations_description'))
                ->url('/admin/operations'),
        ];
    }
}
