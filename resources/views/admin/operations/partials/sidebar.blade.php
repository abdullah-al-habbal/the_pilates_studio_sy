<!-- resources\views\admin\operations\partials\sidebar.blade.php -->
<aside class="lg:col-span-3 space-y-4">
    {{-- Small screens: the menu folds away so the chosen screen is what you see. --}}
    <button type="button" id="nav-toggle" aria-expanded="false" aria-controls="nav-panel"
        class="glass-card flex w-full items-center gap-3 rounded-2xl p-4 text-start font-semibold lg:hidden">
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
        </svg>
        <span>{{ __('dashboard.operations_ui.sidebar.navigation') }}</span>
        <span id="nav-current" class="ms-auto min-w-0 truncate text-slate-500"></span>
    </button>
    <div id="nav-panel" class="glass-card rounded-2xl p-4 max-lg:hidden">
        <h2 class="text-sm font-semibold text-slate-500 uppercase tracking-wider mb-4 px-2">{{ __('dashboard.operations_ui.sidebar.navigation') }}</h2>
        <nav class="space-y-1">
            {{-- A page of its own, not a [data-tab] (tabs.js would route it). --}}
            <a href="{{ route('admin.scheduler.index') }}"
                class="w-full text-start px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z" />
                </svg>
                <span>{{ __('dashboard.operations_ui.sidebar.scheduler_panel') }}</span>
                @if ($sessionsToday > 0)
                    <span class="ms-auto rounded-full bg-primary-100 px-2 py-0.5 text-xs font-bold text-primary-900 dark:bg-primary-900/40 dark:text-primary-200"
                        title="{{ __('dashboard.operations_ui.sidebar.sessions_today') }}">{{ $sessionsToday }}<span class="sr-only"> {{ __('dashboard.operations_ui.sidebar.sessions_today') }}</span></span>
                @endif
            </a>
            <button data-tab="overview"
                class="w-full text-start px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 13h6V4H4v9zm10 7h6v-9h-6v9zM4 20h6v-3H4v3zm10-13h6V4h-6v3z" />
                </svg>
                <span>{{ __('dashboard.operations_ui.insights.overview') }}</span>
            </button>
            @can('finance.view-reports')
                <button data-tab="reports"
                    class="w-full text-start px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 20V10m7 10V4m7 16v-7" />
                    </svg>
                    <span>{{ __('dashboard.operations_ui.insights.reports') }}</span>
                    <span class="ms-auto rounded-full bg-emerald-100 px-2 text-xs font-bold text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200" title="{{ __('dashboard.operations_ui.insights.today_revenue') }}">{{ rescue(fn () => app(\App\Services\Reports\BusinessReportService::class)->todayBadge(), "—") }}</span>
                </button>
            @endcan
            <button data-tab="clients"
                class="w-full text-left px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                </svg>
                <span>{{ __('dashboard.operations_ui.sidebar.clients_packages') }}</span>
            </button>
            <button data-tab="store"
                class="w-full text-left px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path>
                </svg>
                <span>{{ __('dashboard.operations_ui.sidebar.store_inventory') }}</span>
            </button>
            <button data-tab="finance"
                class="w-full text-left px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <span>{{ __('dashboard.operations_ui.sidebar.finance_balance') }}</span>
            </button>
            <button data-tab="classes"
                class="w-full text-left px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v11.494m-9-5.747h18M5.636 5.636l12.728 12.728M18.364 5.636L5.636 18.364" />
                </svg>
                <span>{{ __('dashboard.operations_ui.sidebar.class_management') }}</span>
            </button>
            <button data-tab="notifications"
                class="w-full text-left px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11c0-2.21-1.343-4.088-3.293-4.753A1 1 0 0014 7h-4a1 1 0 00-.707 1.747C7.343 6.912 6 8.79 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0a3 3 0 11-6 0h6z"></path>
                </svg>
                <span>{{ __('dashboard.operations_ui.sidebar.push_notifications') }}</span>
            </button>
            @can('finance.override-rates')
                {{-- Opens the quick rate modal; deliberately not a [data-tab] (tabs.js would route it). --}}
                <button type="button" data-action="update-rates" aria-haspopup="dialog"
                    class="w-full text-left px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" />
                    </svg>
                    <span>{{ __('dashboard.operations_ui.sidebar.currency_rates') }}</span>
                </button>
            @endcan
            @can('finance.approve-expenses')
                <button data-tab="approvals"
                    class="w-full text-left px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>{{ __('dashboard.operations_ui.sidebar.expense_approvals') }}</span>
                </button>
            @endcan
            @can('testimonials.manage')
                <button data-tab="testimonials"
                    class="w-full text-start px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8M8 14h5m8-2a9 9 0 01-13.3 7.9L3 21l1.1-4.700A9 9 0 1121 12z" />
                    </svg>
                    <span>{{ __('dashboard.operations_ui.sidebar.testimonials') }}</span>
                    <span class="ms-auto rounded-full bg-amber-200 px-2 py-0.5 text-xs font-bold text-amber-900">{{ __('dashboard.operations_ui.sidebar.new') }}</span>
                </button>
            @endcan
            @can('settings.manage')
                <button data-tab="settings"
                    class="w-full text-start px-4 py-3 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h10m4 0h2M4 12h2m4 0h10M4 18h8m4 0h4M16 4v4M8 10v4M14 16v4" />
                    </svg>
                    <span>{{ __('dashboard.operations_ui.sidebar.settings') }}</span>
                </button>
            @endcan
        </nav>
        @foreach (app(\App\Records\ScreenRegistry::class)->allowedByGroup() as $group => $screens)
            <h2 class="mt-5 mb-2 px-2 text-sm font-semibold uppercase tracking-wider text-slate-500">{{ __("dashboard.operations_ui.records.groups.{$group}") }}</h2>
            <nav class="space-y-1">
                @foreach ($screens as $screen)
                    <button type="button" data-tab="{{ $screen->key() }}" data-records
                        class="w-full text-start px-4 py-2.5 rounded-xl transition-all flex items-center gap-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                        <span>{{ $screen->text('title') }}</span>
                        @if ($badge = $screen->badge())
                            <span class="ms-auto rounded-full bg-amber-100 px-2 text-xs font-bold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">{{ $badge }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>
        @endforeach
    </div>
</aside>
