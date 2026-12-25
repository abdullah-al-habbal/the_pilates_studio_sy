{{-- The bell. Filled and refreshed by modules/alerts.js. --}}
<x-operations.menu id="alerts-menu" :label="__('dashboard.operations_ui.alerts.title')" icon="notifications" panel="w-96 max-sm:fixed max-sm:inset-x-3 max-sm:w-auto">
    <x-slot:button>
        <span id="alerts-count" data-tone="danger" hidden class="badge absolute -end-1 -top-1 bg-(--tone-solid) px-1.5! text-white"></span>
    </x-slot:button>
    <div class="flex items-center gap-1 border-b border-line py-1 ps-4 pe-2">
        <p class="me-auto font-bold">{{ __('dashboard.operations_ui.alerts.title') }}</p>
        <button type="button" data-alerts-read hidden class="btn btn-sm btn-quiet">{{ __('dashboard.operations_ui.alerts.mark_read') }}</button>
        <button type="button" data-alerts-clear hidden class="btn btn-sm btn-quiet">{{ __('dashboard.operations_ui.alerts.clear') }}</button>
    </div>
    <ul id="alerts-list" class="max-h-96 divide-y divide-line overflow-y-auto"></ul>
    <p id="alerts-empty" class="empty">{{ __('dashboard.operations_ui.alerts.empty') }}</p>
</x-operations.menu>
