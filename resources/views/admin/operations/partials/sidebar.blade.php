{{-- resources/views/admin/operations/partials/sidebar.blade.php: folding, width and the current page are in modules/sidebar.js and tabs.js --}}
@php($nav = fn (string $key) => __("dashboard.operations_ui.sidebar.{$key}"))
@php($groups = app(\App\Records\ScreenRegistry::class)->allowedByGroup())
<aside class="flex min-w-0 flex-col gap-4">
    {{-- Small screens: the menu folds away so the chosen screen is what you see. --}}
    <button type="button" id="nav-toggle" aria-expanded="false" aria-controls="nav-panel"
        class="glass-card flex w-full items-center gap-3 rounded-2xl p-4 text-start font-semibold lg:hidden">
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
        </svg>
        <span>{{ $nav('navigation') }}</span>
        <span id="nav-current" class="ms-auto min-w-0 truncate text-slate-600 dark:text-slate-300"></span>
    </button>
    <nav id="nav-panel" aria-label="{{ $nav('navigation') }}" class="ops-nav glass-card rounded-2xl p-3 max-lg:hidden">
        <button type="button" id="nav-width" aria-expanded="true" aria-controls="nav-panel" title="{{ $nav('narrow') }}"
            data-narrow="{{ $nav('narrow') }}" data-widen="{{ $nav('widen') }}" class="ops-nav-item mb-1 max-lg:hidden">
            <svg class="size-5 shrink-0 rtl:-scale-x-100" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5h16v14H4zM9 5v14m7-9l-2 2 2 2" />
            </svg>
            <span data-nav-label>{{ $nav('narrow') }}</span>
        </button>
        @foreach (['main', ...array_keys($groups)] as $group)
            @php($heading = $group === 'main' ? $nav('main') : __("dashboard.operations_ui.records.groups.{$group}"))
            <section data-nav-section="{{ $group }}">
                <h2>
                    <button type="button" aria-expanded="true" aria-controls="nav-{{ $group }}" title="{{ $heading }}" class="ops-nav-heading">
                        <span data-nav-label>{{ $heading }}</span>
                        <svg class="size-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 9l6 6 6-6" />
                        </svg>
                    </button>
                </h2>
                <ul id="nav-{{ $group }}" class="space-y-1">
                    @if ($group === 'main')
                        {{-- A page of its own, not a [data-tab] (tabs.js would route it). --}}
                        <x-operations.nav-item key="scheduler" :label="$nav('scheduler_panel')" :href="route('admin.scheduler.index')" :badge="$sessionsToday > 0 ? $sessionsToday : null" :badge-title="$nav('sessions_today')" tone="primary" />
                        <x-operations.nav-item key="overview" :label="__('dashboard.operations_ui.insights.overview')" />
                        @can('finance.view-reports')
                            <x-operations.nav-item key="reports" :label="__('dashboard.operations_ui.insights.reports')" :badge="rescue(fn () => app(\App\Services\Reports\BusinessReportService::class)->todayBadge(), '—')" :badge-title="__('dashboard.operations_ui.insights.today_revenue')" tone="emerald" />
                        @endcan
                        <x-operations.nav-item key="clients" :label="$nav('clients_packages')" />
                        <x-operations.nav-item key="store" :label="$nav('store_inventory')" />
                        <x-operations.nav-item key="finance" :label="$nav('finance_balance')" />
                        <x-operations.nav-item key="classes" :label="$nav('class_management')" />
                        <x-operations.nav-item key="notifications" :label="$nav('push_notifications')" />
                        @can('finance.override-rates')
                            {{-- Opens the quick rate dialog; deliberately not a [data-tab]. --}}
                            <x-operations.nav-item key="rates" :label="$nav('currency_rates')" action="update-rates" />
                        @endcan
                        @can('finance.approve-expenses')
                            <x-operations.nav-item key="approvals" :label="$nav('expense_approvals')" />
                        @endcan
                        @can('testimonials.manage')
                            <x-operations.nav-item key="testimonials" :label="$nav('testimonials')" />
                        @endcan
                        @can('settings.manage')
                            <x-operations.nav-item key="settings" :label="$nav('settings')" />
                        @endcan
                    @else
                        @foreach ($groups[$group] as $screen)
                            <x-operations.nav-item :key="$screen->key()" :label="$screen->text('title')" records :badge="$screen->badge()" />
                        @endforeach
                    @endif
                </ul>
            </section>
        @endforeach
    </nav>
</aside>
