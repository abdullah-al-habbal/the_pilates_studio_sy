{{-- One series of magnitudes: one colour, every bar labelled. --}}
<section class="glass-card min-w-0 rounded-2xl p-4">
    <h3 class="font-semibold">{{ $title }}</h3>
    @php($max = max(1, ...array_column($rows, 1) ?: [1]))
    <ul class="mt-3 space-y-3">
        @forelse ($rows as [$name, $count])
            <li>
                <div class="flex items-baseline justify-between gap-3 text-sm">
                    <span class="min-w-0 break-words">{{ $name }}</span>
                    <span class="font-semibold tabular-nums">{{ number_format($count) }}</span>
                </div>
                <div class="mt-1 h-2 rounded bg-slate-100 dark:bg-slate-800" aria-hidden="true">
                    <div class="h-2 rounded bg-primary-600" style="inline-size: {{ round($count / $max * 100) }}%"></div>
                </div>
            </li>
        @empty
            <li class="text-sm text-slate-500">{{ __('dashboard.operations_ui.insights.no_data') }}</li>
        @endforelse
    </ul>
</section>
