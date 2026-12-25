{{-- filePath: resources/views/admin/operations/partials/tab-notifications.blade.php --}}
<div class="space-y-6 ">
    <div class="space-y-1">
        <h2 class="text-2xl font-bold tracking-tight">{{ __('dashboard.operations_ui.notifications.title') }}</h2>
        <p class="text-slate-600 dark:text-slate-300">{{ __('dashboard.operations_ui.notifications.description') }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Compose Form --}}
        <div class="glass-card rounded-2xl p-6 space-y-5">
            <h3 class="text-lg font-bold flex items-center gap-2">
                <span class="text-2xl">🔔</span> {{ __('dashboard.operations_ui.notifications.compose_title') }}
            </h3>

            <div class="space-y-1">
                <label for="notif-title" class="text-sm font-semibold">{{ __('dashboard.notifications.field_title') }}</label>
                <input type="text" id="notif-title" maxlength="255" placeholder="{{ __('dashboard.operations_ui.notifications.title_placeholder') }}"
                    class="w-full px-4 py-3 bg-white dark:bg-slate-900 rounded-xl border border-slate-400 dark:border-slate-600
                           focus:ring-2 focus:ring-primary-500 outline-none text-sm">
                <p class="text-xs text-slate-600 dark:text-slate-300 text-end"><span id="notif-title-count">0</span>/255</p>
            </div>

            <div class="space-y-1">
                <label for="notif-body" class="text-sm font-semibold">{{ __('dashboard.operations_ui.notifications.field_body') }}</label>
                <textarea id="notif-body" rows="4" maxlength="1000"
                    placeholder="{{ __('dashboard.operations_ui.notifications.body_placeholder') }}"
                    class="w-full px-4 py-3 bg-white dark:bg-slate-900 rounded-xl border border-slate-400 dark:border-slate-600
                           focus:ring-2 focus:ring-primary-500 outline-none text-sm resize-none"></textarea>
                <p class="text-xs text-slate-600 dark:text-slate-300 text-end"><span id="notif-body-count">0</span>/1000</p>
            </div>

            {{-- Target --}}
            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold">{{ __('dashboard.operations_ui.notifications.target_audience') }}</legend>
                <div class="flex flex-wrap gap-3">
                    <label class="flex-1 flex items-center gap-3 p-3 rounded-xl cursor-pointer border-2 border-transparent
                                  has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 dark:has-[:checked]:bg-primary-900/20
                                  bg-slate-50 dark:bg-slate-800 transition-all">
                        <input type="radio" name="notif-target" value="all" id="target-all" checked class="accent-primary-600">
                        <div>
                            <p class="text-sm font-bold">{{ __('dashboard.operations_ui.notifications.all_users') }}</p>
                            <p class="text-xs text-slate-600 dark:text-slate-300">{{ __('dashboard.operations_ui.notifications.all_users_desc') }}</p>
                        </div>
                    </label>
                    <label class="flex-1 flex items-center gap-3 p-3 rounded-xl cursor-pointer border-2 border-transparent
                                  has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 dark:has-[:checked]:bg-primary-900/20
                                  bg-slate-50 dark:bg-slate-800 transition-all">
                        <input type="radio" name="notif-target" value="specific" id="target-specific" class="accent-primary-600">
                        <div>
                            <p class="text-sm font-bold">{{ __('dashboard.operations_ui.notifications.specific_users') }}</p>
                            <p class="text-xs text-slate-600 dark:text-slate-300">{{ __('dashboard.operations_ui.notifications.specific_users_desc') }}</p>
                        </div>
                    </label>
                </div>
            </fieldset>

            {{-- User Search (shown when specific is selected) --}}
            <div id="notif-user-picker" class="space-y-3 hidden">
                <div>
                    <label for="notif-user-search" class="mb-1 block text-sm font-semibold">{{ __('dashboard.operations_ui.notifications.specific_users') }}</label>
                    <div id="notif-user-field"></div>
                </div>
                {{-- Selected user tags --}}
                <div id="notif-selected-users" aria-live="polite" class="flex flex-wrap gap-2 min-h-[2rem]">
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('dashboard.operations_ui.notifications.no_users_selected') }}</p>
                </div>
            </div>

            <button id="notif-send-btn" onclick="OperationsNotifications.send()"
                class="w-full bg-primary-600 hover:bg-primary-700 active:scale-[0.98] text-white
                       font-bold py-3 rounded-xl transition-all text-sm flex items-center justify-center gap-2 btn-single-action">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                </svg>
                {{ __('dashboard.operations_ui.notifications.send_button') }}
            </button>
        </div>

        {{-- Results Panel --}}
        <div class="glass-card rounded-2xl p-6 space-y-4">
            <h3 class="text-lg font-bold flex items-center gap-2">
                <span class="text-2xl">📊</span> {{ __('dashboard.operations_ui.notifications.dispatch_results') }}
            </h3>
            <div id="notif-results-panel" role="status"
                class="h-64 flex items-center justify-center text-slate-600 dark:text-slate-300 text-sm text-center rounded-xl
                       bg-slate-50 dark:bg-slate-800 border border-dashed border-slate-200 dark:border-slate-700">
                <div>
                    <p class="text-3xl mb-2">📭</p>
                    <p>{{ __('dashboard.operations_ui.notifications.no_dispatch') }}</p>
                </div>
            </div>

            <div id="notif-history" class="space-y-2 max-h-64 overflow-y-auto"></div>
        </div>

    </div>
</div>