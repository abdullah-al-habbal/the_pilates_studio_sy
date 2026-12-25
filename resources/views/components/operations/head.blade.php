{{-- What the <head> of every panel page has: signed in or not. --}}
@props(['title', 'pickers' => false])
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} – {{ config('app.name') }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
@if ($pickers)
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/ar.js"></script>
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
