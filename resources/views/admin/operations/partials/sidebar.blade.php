{{-- resources/views/admin/operations/partials/sidebar.blade.php: folding, width and the current page are in modules/sidebar.js and tabs.js --}}
@php($nav = fn (string $key) => __("dashboard.operations_ui.sidebar.{$key}"))
@php($title = fn (string $screen) => __("dashboard.operations_ui.{$screen}.title"))
@php($groups = app(\App\Records\ScreenRegistry::class)->allowedByGroup())
<aside class="flex min-w-0 flex-col gap-4">
    {{-- Small screens: the menu folds away so the chosen screen is what you see. --}}
    <button type="button" id="nav-toggle" aria-expanded="false" aria-controls="nav-panel"
        class="card flex w-full items-center gap-3 text-start font-semibold lg:hidden">
        <x-operations.icon name="menu" />
        <span>{{ $nav('navigation') }}</span>
        <span id="nav-current" class="ms-auto min-w-0 truncate text-muted"></span>
    </button>
    <nav id="nav-panel" aria-label="{{ $nav('navigation') }}" class="nav card p-3! max-lg:hidden">
        <button type="button" id="nav-width" aria-expanded="true" aria-controls="nav-panel" title="{{ $nav('narrow') }}"
            data-narrow="{{ $nav('narrow') }}" data-widen="{{ $nav('widen') }}" class="nav-item mb-1 max-lg:hidden">
            <x-operations.icon name="menu-width" class="rtl:-scale-x-100" />
            <span data-nav-label>{{ $nav('narrow') }}</span>
        </button>
        @foreach (['main', ...array_keys($groups)] as $group)
            @php($heading = $group === 'main' ? $nav('main') : __("dashboard.operations_ui.records.groups.{$group}"))
            <section data-nav-section="{{ $group }}">
                <h2>
                    <button type="button" aria-expanded="true" aria-controls="nav-{{ $group }}" title="{{ $heading }}" class="nav-heading">
                        <span data-nav-label>{{ $heading }}</span>
                        <span class="chevron" aria-hidden="true"></span>
                    </button>
                </h2>
                <ul id="nav-{{ $group }}" class="space-y-1">
                    @if ($group === 'main')
                        {{-- A page of its own, not a [data-tab] (tabs.js would route it). --}}
                        <x-operations.nav-item key="scheduler" :label="$nav('scheduler_panel')" :href="route('admin.scheduler.index')" :badge="$sessionsToday > 0 ? $sessionsToday : null" :badge-title="$nav('sessions_today')" tone="info" />
                        <x-operations.nav-item key="overview" :label="__('dashboard.operations_ui.insights.overview')" />
                        @can('finance.view-reports')
                            <x-operations.nav-item key="reports" :label="__('dashboard.operations_ui.insights.reports')" :badge="rescue(fn () => app(\App\Services\Reports\BusinessReportService::class)->todayBadge(), '—')" :badge-title="__('dashboard.operations_ui.insights.today_revenue')" tone="success" />
                        @endcan
                        <x-operations.nav-item key="clients" :label="$title('clients')" />
                        <x-operations.nav-item key="store" :label="$title('store')" />
                        <x-operations.nav-item key="finance" :label="$title('finance')" />
                        <x-operations.nav-item key="classes" :label="$title('classes')" />
                        <x-operations.nav-item key="notifications" :label="$title('notifications')" />
                        @can('finance.override-rates')
                            {{-- Opens the quick rate dialog; deliberately not a [data-tab]. --}}
                            <x-operations.nav-item key="rates" :label="$nav('currency_rates')" action="update-rates" />
                        @endcan
                        @can('finance.approve-expenses')
                            <x-operations.nav-item key="approvals" :label="$title('approvals')" />
                        @endcan
                        @can('testimonials.manage')
                            <x-operations.nav-item key="testimonials" :label="$title('testimonials')" />
                        @endcan
                        @can('settings.manage')
                            <x-operations.nav-item key="settings" :label="$title('settings')" />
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
