{{-- Filled by public/js/operations/modules/clients.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.clients.{$key}"))
<div data-list-root class="space-y-4">
    <x-operations.page-header :title="$t('title')" :description="$t('description')">
        <button type="button" data-client-add class="btn btn-primary"><span aria-hidden="true">+</span> {{ $t('add_client_button') }}</button>
    </x-operations.page-header>
    <search class="toolbar">
        <x-operations.search id="clients-search" :placeholder="$t('search_placeholder')" />
    </search>
    <div id="clients-ranking" role="group" aria-label="{{ __('dashboard.operations_ui.records.filters') }}" class="flex flex-wrap gap-2">
        @foreach (['best_user', 'most_active_booking', 'best_seller', 'most_attended'] as $filter)
            <button type="button" data-filter="{{ $filter }}" aria-pressed="false" class="btn">{{ $t("stats_{$filter}") }}</button>
        @endforeach
    </div>
    <x-operations.list name="clients" :title="$t('title')" :columns="array_map(fn (string $column) => $t('table_' . $column), ['client', 'phone', 'status', 'current_package', 'sessions'])" />
</div>
