{{-- A button that opens a short list. modules/menu.js closes it on Esc and on a press elsewhere. --}}
@props(['label', 'icon' => null, 'button' => null, 'panel' => null])
<details data-menu {{ $attributes }}>
    <summary class="btn btn-quiet px-2!" title="{{ $label }}">
        @if ($icon) <x-operations.icon :name="$icon" /> @endif
        {{ $button }}
        <span class="sr-only">{{ $label }}</span>
    </summary>
    <div class="menu {{ $panel }}">{{ $slot }}</div>
</details>
