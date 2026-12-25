{{-- What the <head> of every panel page has: signed in or not. Nothing comes from another server. --}}
@props(['title', 'pickers' => false])
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} – {{ config('app.name') }}</title>
@if ($pickers)
    <script defer src="{{ \App\Support\Assets\VersionedAsset::url('js/vendor/flatpickr/flatpickr.min.js') }}"></script>
    <script defer src="{{ \App\Support\Assets\VersionedAsset::url('js/vendor/flatpickr/ar.js') }}"></script>
@endif
@vite('resources/css/operations.css')
{{-- Before the first paint: neither the theme nor a narrow menu may start as the other one. --}}
<script>
    (() => {
        const root = document.documentElement;
        const theme = localStorage.getItem('operations-theme');
        root.classList.toggle('dark', theme ? theme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches);
        if (localStorage.getItem('operations-menu') === 'narrow') root.dataset.menu = 'narrow';
    })();
</script>
{{ $slot }}
