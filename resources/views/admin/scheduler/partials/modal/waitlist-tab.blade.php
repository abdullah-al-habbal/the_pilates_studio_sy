{{-- resources/views/admin/scheduler/partials/modal/waitlist-tab.blade.php --}}
<div id="tab-waitlist" class="hidden space-y-4" aria-labelledby="tab-btn-waitlist">
    {{-- Whether this session takes new clients, and why not (full / free spots / started / cancelled ...).
         Text comes from the server (waitlist.states.*); colour from data-state. Polite live region. --}}
    <p id="waitlist-state" role="status" data-state=""
        class="hidden text-sm font-medium rounded-2xl p-4 border-s-4
               data-[state=open]:bg-violet-50 data-[state=open]:border-violet-500 data-[state=open]:text-violet-800
               dark:data-[state=open]:bg-violet-900/20 dark:data-[state=open]:text-violet-200
               data-[state=free_spots]:bg-amber-50 data-[state=free_spots]:border-amber-500 data-[state=free_spots]:text-amber-800
               dark:data-[state=free_spots]:bg-amber-900/20 dark:data-[state=free_spots]:text-amber-200
               bg-gray-50 border-gray-300 text-gray-600 dark:bg-gray-800/40 dark:text-gray-300"></p>
    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('waitlist.admin.eligibility_hint') }}</p>

    <div id="waitlist-urgent" role="status"
        class="hidden flex items-center gap-3 p-4 rounded-2xl bg-red-50 dark:bg-red-900/20 border-s-4 border-red-600 text-red-700 dark:text-red-300">
        <span class="font-black text-sm">{{ __('waitlist.admin.urgent_badge') }}</span>
        <span class="text-xs font-medium">{{ __('waitlist.admin.open_spots') }}: <span id="waitlist-open-spots" class="tabular-nums">0</span></span>
    </div>
    <button id="waitlist-assign-next" type="button" hidden
        class="px-4 py-2 rounded-xl bg-violet-700 text-white text-sm font-bold hover:bg-violet-800 disabled:opacity-50">
        {{ __('waitlist.admin.assign_next') }}
    </button>

    <form id="waitlist-add-form" class="hidden flex gap-2 items-end" novalidate>
        <div class="flex-1">
            <label for="waitlist-add-input" class="block text-xs font-bold text-gray-600 dark:text-gray-300 mb-1">
                {{ __('waitlist.admin.add_client') }}
            </label>
            <input id="waitlist-add-input" type="text" list="waitlist-add-options" autocomplete="off"
                placeholder="{{ __('waitlist.admin.search_placeholder') }}"
                class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-2 text-sm">
            <datalist id="waitlist-add-options"></datalist>
        </div>
        <button id="waitlist-add-submit" type="submit"
            class="shrink-0 px-4 py-2 rounded-xl bg-primary-600 text-white text-sm font-bold disabled:opacity-50">
            {{ __('waitlist.admin.add_client') }}
        </button>
    </form>
    <p id="waitlist-add-empty" class="hidden text-xs text-gray-500 dark:text-gray-400"></p>
    <p id="waitlist-error" class="hidden text-xs font-bold text-red-600" role="alert"></p>

    <div id="waitlist-skeleton" class="hidden space-y-3">
        @for ($i = 0; $i < 2; $i++)
            <div class="h-14 bg-gray-50 dark:bg-gray-800/50 rounded-2xl animate-pulse"></div>
        @endfor
    </div>

    <p id="waitlist-empty" class="hidden text-sm text-gray-400 text-center py-10">{{ __('waitlist.admin.empty') }}</p>

    <ol id="waitlist-list" class="hidden grid gap-2"></ol>
</div>
