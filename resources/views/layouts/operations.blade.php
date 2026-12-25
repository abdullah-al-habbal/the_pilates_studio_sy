{{-- filePath: /home/lenovo/work/projects/the_pilates_studio_sy/resources/views/layouts/operations.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('dashboard.navigation.groups.operations') }} – {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/ar.js"></script>
    @vite('resources/css/operations.css')
    {{-- Before the first paint, so a narrow menu does not start wide. --}}
    <script>if (localStorage.getItem('operations-menu') === 'narrow') document.documentElement.dataset.menu = 'narrow';</script>
</head>

<body class="bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 antialiased min-h-screen"
    data-currency-symbol="{{ $defaultCurrency->symbol }}" data-currency-code="{{ $defaultCurrency->code }}"
    data-currency-decimals="{{ $defaultCurrency->decimal_places }}">
    <nav class="sticky top-0 z-50 glass-card border-b px-3 py-3 flex justify-between items-center gap-2 sm:px-6">
        <div class="flex items-center gap-3">
            @include('admin.operations.partials.brand')
            <h1 class="text-xl font-bold tracking-tight max-sm:sr-only"><a href="{{ route('admin.operations.index') }}">{{ __('dashboard.navigation.groups.operations') }}</a></h1>
            <a href="{{ route('admin.scheduler.index') }}"
                class="px-3 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl font-bold text-sm transition-all flex items-center gap-2 sm:px-4">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z" />
                </svg>
                <span class="whitespace-nowrap max-[399px]:sr-only">{{ __('dashboard.navigation.scheduler') }}</span>
            </a>
        </div>

        <div class="flex items-center sm:gap-2">
            {{-- Shown only while the browser is offline (main.js). --}}
            <p id="connection-status" role="status" class="rounded-full bg-amber-100 text-xs font-bold text-amber-900 not-empty:px-3 not-empty:py-1 dark:bg-amber-900/40 dark:text-amber-200"></p>
            @include('admin.operations.partials.language-switcher')
            @include('admin.operations.partials.theme-toggle')
            @include('admin.operations.partials.alerts-menu')
            @include('admin.operations.partials.account-menu')
        </div>
    </nav>

    <main class="w-full px-3 py-4 sm:px-6 sm:py-6">
        @yield('content')
    </main>

    {{-- Filled by OperationsUI.openModal(). --}}
    <dialog id="modal" aria-labelledby="modal-title"
        class="rate-dialog glass-card rounded-2xl shadow-2xl w-[calc(100%-1rem)] max-w-4xl p-0 text-slate-900 dark:text-slate-100">
        <div class="sticky top-0 z-20 border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <h1 id="modal-title" tabindex="-1" class="min-w-0 text-lg font-bold break-words outline-none"></h1>
                <button type="button" onclick="OperationsUI.closeModal()" aria-label="{{ __('dashboard.operations_ui.records.close') }}"
                    class="h-11 w-11 shrink-0 rounded-lg text-2xl leading-none hover:bg-slate-100 dark:hover:bg-slate-800">&times;</button>
            </div>
            <div id="modal-toasts" class="flex flex-col gap-2 px-4 not-empty:pb-3 sm:px-6"></div>
        </div>
        <div id="modal-container" class="p-4 sm:p-6"></div>
        <div id="modal-announce-polite" role="status" aria-live="polite" class="sr-only"></div>
        <div id="modal-announce-assertive" role="alert" aria-live="assertive" class="sr-only"></div>
    </dialog>

    {{-- Filled by OperationsUI.announce(): every toast is also read to screen readers. --}}
    <div id="announce-polite" role="status" aria-live="polite" class="sr-only"></div>
    <div id="announce-assertive" role="alert" aria-live="assertive" class="sr-only"></div>
    <div id="toast-container" class="fixed bottom-6 end-6 z-[200] flex max-w-[calc(100vw-3rem)] flex-col gap-3"></div>

    @php
        use Illuminate\Support\Arr;
        $operationsTranslations = Arr::dot([
            'operations_ui' => __('dashboard.operations_ui'),
        ]);
    @endphp
    <script>
        window.OperationsTranslations = @json($operationsTranslations);
        window.__ = function(key) {
            return window.OperationsTranslations[key] || key;
        };
    </script>

    {{-- Versioned URLs: the host caches /js for 7 days. The import map versions the modules main.js imports. --}}
    <script type="importmap">@json(\App\Support\Assets\VersionedAsset::importMap('js/operations'), JSON_UNESCAPED_SLASHES)</script>
    <script src="{{ \App\Support\Assets\VersionedAsset::url('js/operations/api.js') }}"></script>
    <script src="{{ \App\Support\Assets\VersionedAsset::url('js/operations/ui.js') }}"></script>
    <script type="module" src="{{ \App\Support\Assets\VersionedAsset::url('js/operations/main.js') }}"></script>
</body>

</html>
