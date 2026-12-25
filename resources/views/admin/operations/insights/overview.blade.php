<div class="space-y-6">
    <x-operations.tiles :tiles="$headline" />

    <section class="card">
        <h3 class="section-title">{{ __('dashboard.widgets.attendance_trend.heading') }}</h3>
        @php($top = max(1, ...array_values($trend) ?: [1]))
        <p class="hint">{{ __('dashboard.operations_ui.insights.highest', ['count' => max([0, ...array_values($trend)])]) }}</p>
        <div class="mt-3 flex h-32 items-end gap-0.5 border-b border-line" aria-hidden="true">
            @foreach ($trend as $date => $count)
                <div class="flex h-full flex-1 items-end" title="{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('j M') }}: {{ $count }}">
                    <div class="w-full rounded-t bg-accent" style="block-size: {{ round($count / $top * 100) }}%"></div>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-xs text-muted">
            <span>{{ \Illuminate\Support\Carbon::parse(array_key_first($trend))->translatedFormat('j M') }}</span>
            <span>{{ \Illuminate\Support\Carbon::parse(array_key_last($trend))->translatedFormat('j M') }}</span>
        </div>
        <details data-fold="overview.trend">
            <summary class="disclosure w-fit"><span class="chevron" aria-hidden="true"></span>{{ __('dashboard.operations_ui.insights.as_table') }}</summary>
            <ul class="grid grid-cols-2 gap-x-6 text-sm @2xl:grid-cols-4">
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

    <section class="space-y-3">
        <h3 class="section-title">{{ array_key_first($groups) }}</h3>
        <x-operations.tiles :tiles="array_first($groups)" />
    </section>

    <div class="space-y-3">
        @foreach (array_slice($groups, 1) as $heading => $tiles)
            <x-operations.fold :key="'overview.' . $heading" :title="$heading"><x-operations.tiles :tiles="$tiles" inside /></x-operations.fold>
        @endforeach
    </div>
</div>
