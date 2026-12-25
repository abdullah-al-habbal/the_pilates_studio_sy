{{-- resources/views/layouts/operations-guest.blade.php: the look of layouts/operations for someone not signed in. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">

<head>
    <x-operations.head :title="$__env->yieldContent('title')">
        <meta name="robots" content="noindex">
    </x-operations.head>
</head>

<body class="min-h-screen antialiased">
    <x-operations.header>
        @include('admin.operations.partials.language-switcher')
        @include('admin.operations.partials.theme-toggle')
    </x-operations.header>

    <main class="px-4 py-8 sm:px-6 sm:py-16">
        @yield('content')
    </main>

    <script type="importmap">@json(\App\Support\Assets\VersionedAsset::importMap('js/operations'), JSON_UNESCAPED_SLASHES)</script>
    <script type="module" src="{{ \App\Support\Assets\VersionedAsset::url('js/operations/guest.js') }}"></script>
</body>

</html>
