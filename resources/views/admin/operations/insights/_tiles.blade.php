<dl class="grid grid-cols-2 gap-3 @2xl:grid-cols-3 @5xl:grid-cols-4">
    @foreach ($tiles as [$label, $value, $note])
        <div class="glass-card min-w-0 rounded-2xl p-4">
            <dt class="text-sm text-slate-500 dark:text-slate-400">{{ $label }}</dt>
            <dd class="mt-1 text-xl font-bold break-words">{{ $value }}</dd>
            @if ($note)
                <dd class="mt-1 text-xs text-slate-500 dark:text-slate-400 break-words">{{ $note }}</dd>
            @endif
        </div>
    @endforeach
</dl>
