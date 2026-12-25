{{-- Filled by public/js/operations/modules/settings.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.settings.{$key}"))
<div class="space-y-4">
    <x-operations.page-header :title="$t('title')" :description="$t('description')" />
    <search class="toolbar"><x-operations.search id="settings-search" :placeholder="$t('search_placeholder')" /></search>
    <div id="settings-missing"></div>
    <p id="settings-status" role="status" class="sr-only"></p>
    <div class="grid items-start gap-6 xl:grid-cols-[15rem_minmax(0,1fr)]">
        <nav id="settings-groups" aria-label="{{ $t('groups_label') }}" class="flex flex-wrap gap-2 xl:flex-col"></nav>
        <div id="settings-list" data-list class="min-w-0 space-y-6"><x-operations.loading /></div>
    </div>
</div>
