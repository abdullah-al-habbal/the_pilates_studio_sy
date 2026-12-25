{{-- Filled by public/js/operations/modules/schedule.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.schedule.{$key}"))
<div data-list-root class="space-y-4">
    <x-operations.page-header :title="$t('title')" :description="$t('description')">
        <button type="button" data-schedule-today class="btn btn-primary">{{ $t('today') }}</button>
        <button type="button" data-schedule-refresh class="btn">{{ $t('refresh') }}</button>
    </x-operations.page-header>
    <search class="toolbar">
        <div data-filter-field>
            <label for="schedule-date" class="label">{{ $t('day') }}</label>
            <input id="schedule-date" type="text" data-control="date" data-operations-picker="date" class="input">
        </div>
        <x-operations.filter list="schedule" name="instructor_id" :label="$t('instructor')" />
        <x-operations.filter list="schedule" name="category_id" :label="$t('category')" />
        <button type="button" data-filters-reset hidden class="btn btn-quiet">{{ __('dashboard.operations_ui.records.reset') }}</button>
    </search>
    <x-operations.list name="schedule" :title="$t('title')" :columns="array_map(fn (string $column) => $t('column_' . $column), ['class', 'time', 'seats', 'status'])" />
</div>
