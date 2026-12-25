{{-- One series of magnitudes: one colour, every bar labelled. --}}
<section class="card">
    <h3 class="section-title">{{ $title }}</h3>
    @php($max = max(1, ...array_column($rows, 1) ?: [1]))
    <ul class="mt-3 space-y-3">
        @forelse ($rows as [$name, $count])
            <li>
                <div class="flex items-baseline justify-between gap-3 text-sm">
                    <span class="min-w-0 break-words">{{ $name }}</span>
                    <b class="tabular-nums">{{ number_format($count) }}</b>
                </div>
                <div class="mt-1 h-2 rounded-full bg-sunken" aria-hidden="true">
                    <div class="h-2 rounded-full bg-accent" style="inline-size: {{ round($count / $max * 100) }}%"></div>
                </div>
            </li>
        @empty
            <li class="hint">{{ __('dashboard.operations_ui.insights.no_data') }}</li>
        @endforelse
    </ul>
</section>
