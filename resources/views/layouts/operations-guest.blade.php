{{-- resources/views/layouts/operations-guest.blade.php: the look of layouts/operations for someone not signed in. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') – {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @vite('resources/css/operations.css')
</head>

<body class="bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 antialiased min-h-screen">
    <header class="sticky top-0 z-50 glass-card border-b px-4 py-3 flex justify-between items-center sm:px-6">
        <div class="flex items-center gap-3">
            @include('admin.operations.partials.brand')
            <h1 class="text-xl font-bold tracking-tight">{{ __('dashboard.navigation.groups.operations') }} <span class="text-primary-500">Hub</span></h1>
        </div>
        <div class="flex items-center gap-2 sm:gap-4">
            @include('admin.operations.partials.language-switcher')
            @include('admin.operations.partials.theme-toggle')
        </div>
    </header>

    <main class="px-4 py-8 sm:px-6 sm:py-16">
        @yield('content')
    </main>

    <script type="importmap">@json(\App\Support\Assets\VersionedAsset::importMap('js/operations'), JSON_UNESCAPED_SLASHES)</script>
    <script type="module" src="{{ \App\Support\Assets\VersionedAsset::url('js/operations/guest.js') }}"></script>
</body>

</html>
