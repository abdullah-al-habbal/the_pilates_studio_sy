{{-- resources/views/admin/operations/partials/account-menu.blade.php --}}
<details class="relative" data-header-menu>
    <summary class="flex list-none cursor-pointer select-none items-center gap-2 rounded-lg px-2 py-2 text-sm font-medium transition-colors hover:bg-slate-100 dark:hover:bg-slate-800">
        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
        </svg>
        <span class="max-w-32 truncate max-lg:sr-only">{{ auth()->user()->fullname }}</span>
    </summary>
    <div class="absolute end-0 z-50 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white text-sm shadow-xl dark:border-slate-800 dark:bg-slate-900">
        <p class="truncate border-b border-slate-200 px-4 py-3 text-slate-500 dark:border-slate-800 dark:text-slate-400" dir="auto">{{ auth()->user()->email }}</p>
        <a href="{{ route('admin.profile') }}" class="block px-4 py-3 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('dashboard.operations_ui.profile.title') }}</a>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="w-full px-4 py-3 text-start text-rose-700 hover:bg-slate-100 dark:text-rose-400 dark:hover:bg-slate-800">{{ __('dashboard.operations_ui.auth.sign_out') }}</button>
        </form>
    </div>
</details>
