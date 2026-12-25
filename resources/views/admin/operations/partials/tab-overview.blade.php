{{-- Filled by public/js/operations/modules/insights.js --}}
<div class="space-y-4">
    <x-operations.page-header :title="__('dashboard.operations_ui.insights.overview')">
        <button type="button" data-refresh class="btn">{{ __('dashboard.operations_ui.insights.refresh') }}</button>
    </x-operations.page-header>
    <div id="overview-body" data-list aria-live="off"><x-operations.loading /></div>
</div>
