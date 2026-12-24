<div class="space-y-6">
    @include('admin.operations.insights._tiles', ['tiles' => $headline])

    <section class="glass-card rounded-2xl p-4">
        <h3 class="font-semibold">{{ __('dashboard.widgets.attendance_trend.heading') }}</h3>
        @php($top = max(1, ...array_values($trend) ?: [1]))
        <p class="mt-1 text-xs text-slate-500">{{ __('dashboard.operations_ui.insights.highest', ['count' => max([0, ...array_values($trend)])]) }}</p>
        <div class="mt-3 flex h-32 items-end gap-0.5 border-b border-slate-200 dark:border-slate-700" aria-hidden="true">
            @foreach ($trend as $date => $count)
                <div class="flex h-full flex-1 items-end" title="{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('j M') }}: {{ $count }}">
                    <div class="w-full rounded-t bg-primary-600" style="block-size: {{ round($count / $top * 100) }}%"></div>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-xs text-slate-500">
            <span>{{ \Illuminate\Support\Carbon::parse(array_key_first($trend))->translatedFormat('j M') }}</span>
            <span>{{ \Illuminate\Support\Carbon::parse(array_key_last($trend))->translatedFormat('j M') }}</span>
        </div>
        <details class="mt-2">
            <summary class="cursor-pointer text-sm font-medium">{{ __('dashboard.operations_ui.insights.as_table') }}</summary>
            <ul class="mt-2 grid grid-cols-2 gap-x-6 text-sm @2xl:grid-cols-4">
                @foreach ($trend as $date => $count)
                    <li class="flex justify-between gap-2 py-0.5">
                        <span>{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('j M') }}</span>
                        <span class="tabular-nums">{{ $count }}</span>
                    </li>
                @endforeach
            </ul>
        </details>
    </section>

    <div class="grid gap-4 @3xl:grid-cols-2">
        @include('admin.operations.insights._bars', ['title' => __('dashboard.widgets.category_performance.heading'), 'rows' => $categories])
        @include('admin.operations.insights._bars', ['title' => __('dashboard.widgets.top_instructors.table_heading'), 'rows' => $instructors])
    </div>

    @foreach ($groups as $heading => $tiles)
        <section class="space-y-3">
            <h3 class="text-lg font-semibold">{{ $heading }}</h3>
            @include('admin.operations.insights._tiles', ['tiles' => $tiles])
        </section>
    @endforeach
</div>
