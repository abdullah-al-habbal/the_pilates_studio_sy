{{-- Filled by public/js/operations/modules/approvals.js --}}
<div data-list-root class="space-y-4">
    <x-operations.page-header :title="__('dashboard.operations_ui.approvals.title')" :description="__('dashboard.operations_ui.approvals.description')" />
    <search class="toolbar"><x-operations.search id="approvals-search" :placeholder="__('dashboard.operations_ui.approvals.search')" /></search>
    <x-operations.list name="approvals" :title="__('dashboard.operations_ui.approvals.title')" />
</div>
