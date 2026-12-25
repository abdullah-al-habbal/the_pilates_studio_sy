{{-- What is needed now and then, under its title. It stays as it was left: modules/shared/fold.js has the same one. --}}
@props(['key', 'title', 'count' => null, 'open' => false])
<details data-fold="{{ $key }}" @if ($open) data-open open @endif {{ $attributes->class('card py-0!') }}>
    <summary class="disclosure"><span class="chevron" aria-hidden="true"></span>{{ $title }}@if ($count !== null) <span class="badge" data-tone="muted">{{ $count }}</span>@endif</summary>
    <div class="pb-4">{{ $slot }}</div>
</details>
