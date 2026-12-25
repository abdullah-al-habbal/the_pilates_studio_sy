{{-- Filled by public/js/operations/modules/store.js --}}
<div data-list-root class="space-y-4">
    <x-operations.page-header :title="__('dashboard.operations_ui.store.title')" :description="__('dashboard.operations_ui.store.description')" />
    <search class="toolbar"><x-operations.search id="store-search" /></search>
    <x-operations.list name="store" :title="__('dashboard.operations_ui.store.title')" />
</div>
