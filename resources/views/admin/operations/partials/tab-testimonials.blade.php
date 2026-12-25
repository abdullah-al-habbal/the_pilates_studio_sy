{{-- Filled by public/js/operations/modules/testimonials.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.testimonials.{$key}"))
<div data-list-root class="space-y-4">
    <x-operations.page-header :title="$t('title')" :description="$t('description')">
        <button type="button" data-testimonial-add class="btn btn-primary"><span aria-hidden="true">+</span> {{ $t('add') }}</button>
    </x-operations.page-header>
    <search class="toolbar">
        <x-operations.search id="testimonials-search" :placeholder="$t('search_placeholder')" />
        <x-operations.filter list="testimonials" name="status" :label="$t('filter_label')" :options="['all' => $t('filter_all'), 'shown' => $t('filter_shown'), 'hidden' => $t('filter_hidden')]" />
        <x-operations.filter list="testimonials" name="sort" :label="__('dashboard.operations_ui.records.sort')" :options="['order' => $t('sort_order'), 'newest' => __('dashboard.operations_ui.records.sort_newest'), 'oldest' => __('dashboard.operations_ui.records.sort_oldest')]" />
    </search>
    <x-operations.list name="testimonials" :title="$t('title')">
        <x-slot:before><div id="testimonials-bulk"></div></x-slot:before>
    </x-operations.list>
</div>
