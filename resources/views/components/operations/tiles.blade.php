{{-- Figures with their names: a list of [name, value, note]. --}}
@props(['tiles'])
<dl {{ $attributes->class('tiles') }}>
    @foreach ($tiles as $tile)
        <div class="tile card">
            <dt>{{ $tile[0] }}</dt>
            <dd>{{ $tile[1] }}</dd>
            @if ($tile[2] ?? null)
                <dd>{{ $tile[2] }}</dd>
            @endif
        </div>
    @endforeach
</dl>
