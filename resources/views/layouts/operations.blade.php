{{-- resources/views/layouts/operations.blade.php: every page of the panel for a signed-in admin. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">

<head>
    <x-operations.head :title="__('dashboard.navigation.groups.operations')" pickers>
        <meta name="csrf-token" content="{{ csrf_token() }}">
    </x-operations.head>
</head>

<body data-user="{{ auth()->id() }}" class="min-h-screen antialiased">
    <x-operations.header :href="route('admin.operations.index')">
        <x-slot:links>
            <a href="{{ route('admin.operations.index') . '#schedule' }}" class="btn">
                <x-operations.icon name="schedule" />
                <span class="whitespace-nowrap max-[399px]:sr-only">{{ __('dashboard.operations_ui.schedule.title') }}</span>
            </a>
        </x-slot:links>
        {{-- Shown only while the browser is offline (main.js). --}}
        <p id="connection-status" role="status" data-tone="warning" class="badge empty:hidden"></p>
        @include('admin.operations.partials.language-switcher')
        @include('admin.operations.partials.theme-toggle')
        @include('admin.operations.partials.alerts-menu')
        <x-operations.menu :label="auth()->user()->fullname" icon="account" panel="w-56">
            <p class="truncate border-b border-line px-4 py-3 text-muted" dir="auto">{{ auth()->user()->email }}</p>
            <a href="{{ route('admin.profile') }}" class="menu-item">{{ __('dashboard.operations_ui.profile.title') }}</a>
            <form method="POST" action="{{ route('admin.logout') }}" data-sign-out>
                @csrf
                <button type="submit" class="menu-item" data-danger>{{ __('dashboard.operations_ui.auth.sign_out') }}</button>
            </form>
        </x-operations.menu>
    </x-operations.header>

    <main class="w-full px-3 py-4 sm:px-6 sm:py-6">
        @yield('content')
    </main>

    {{-- Filled by modules/shared/toast.js: every toast is also read to screen readers. --}}
    <div data-announce="polite" role="status" aria-live="polite" class="sr-only"></div>
    <div data-announce="assertive" role="alert" aria-live="assertive" class="sr-only"></div>
    <div data-toasts class="toasts fixed end-6 bottom-6 z-[200] max-w-[calc(100vw-3rem)]"></div>

    <script>
        window.OperationsTranslations = @json(\Illuminate\Support\Arr::dot(['operations_ui' => __('dashboard.operations_ui')]));
        window.__ = (key) => window.OperationsTranslations[key] || key;
    </script>

    {{-- Versioned URLs: the host caches /js for 7 days. The import map versions the modules main.js imports. --}}
    <script type="importmap">@json(\App\Support\Assets\VersionedAsset::importMap('js/operations'), JSON_UNESCAPED_SLASHES)</script>
    <script src="{{ \App\Support\Assets\VersionedAsset::url('js/operations/api.js') }}"></script>
    <script type="module" src="{{ \App\Support\Assets\VersionedAsset::url('js/operations/main.js') }}"></script>
</body>

</html>
