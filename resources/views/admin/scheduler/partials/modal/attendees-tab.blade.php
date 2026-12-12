{{-- resources/views/admin/scheduler/partials/modal/attendees-tab.blade.php --}}
<div id="tab-attendees" class="hidden space-y-4">
    <div id="capacity-bar-wrap"
        class="hidden bg-gray-50 dark:bg-gray-800/40 rounded-2xl p-4 border border-gray-100 dark:border-gray-800">
        <div
            class="flex items-center justify-between text-[10px] font-black uppercase tracking-widest text-gray-500 mb-2">
            <span>{{ __('dashboard.scheduler_ui.modal.live_engagement') }}</span>
            <span class="text-primary-600 dark:text-primary-400"><span id="capacity-reserved">0</span> /
                <span id="capacity-total">0</span> {{ __('dashboard.scheduler_ui.modal.reserved') }}</span>
        </div>
        <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2 relative overflow-hidden">
            <div id="capacity-bar-fill" class="h-full rounded-full transition-all duration-1000 ease-out bg-primary-500"
                style="width:0%">
            </div>
        </div>
    </div>

    <div id="attendees-skeleton" class="hidden space-y-3">
        @for ($i = 0; $i < 3; $i++)
            <div class="h-16 bg-gray-50 dark:bg-gray-800/50 rounded-2xl animate-pulse"></div>
        @endfor
    </div>

    <div id="attendees-error" class="hidden flex flex-col items-center py-16 gap-4 text-red-400">
        <div
            class="w-16 h-16 bg-red-100 dark:bg-red-900/30 rounded-full flex items-center justify-center border border-red-200 dark:border-red-800">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M12 8v4m0 4h.01M21 12A9 9 0 113 12a9 9 0 0118 0z" />
            </svg>
        </div>
        <p class="text-sm font-bold text-red-500">{{ __('dashboard.scheduler_ui.modal.unable_to_load_reservations') }}</p>
        <p id="attendees-error-message" class="text-xs text-red-300">{{ __('dashboard.scheduler_ui.modal.fetch_error') }}</p>
        <button type="button" id="btn-retry-attendees"
            onclick="Scheduler.modal.retry()"
            class="mt-2 px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-500 transition-colors">
            {{ __('dashboard.scheduler_ui.error_state.retry') }}
        </button>
    </div>

    <div id="attendees-empty" class="hidden flex flex-col items-center py-16 gap-4 text-gray-400">
        <div
            class="w-16 h-16 bg-gray-50 dark:bg-gray-800/50 rounded-full flex items-center justify-center border border-gray-100 dark:border-gray-800">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0" />
            </svg>
        </div>
        <p class="text-sm font-bold text-gray-500">{{ __('dashboard.scheduler_ui.modal.no_reservations_title') }}</p>
        <p class="text-xs text-gray-400">{{ __('dashboard.scheduler_ui.modal.no_reservations_desc') }}</p>
    </div>

    <div id="attendees-list" class="hidden grid gap-3"></div>
</div>