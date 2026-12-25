{{-- Filled by public/js/operations/modules/classes.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.classes.{$key}"))
@php($common = fn (string $key) => __("dashboard.operations_ui.records.{$key}"))
<div data-list-root class="space-y-4">
    <x-operations.page-header :title="$t('title')" :description="$t('description')">
        <button type="button" id="classes-create-button" class="btn btn-primary"><span aria-hidden="true">+</span> {{ $t('create') }}</button>
    </x-operations.page-header>
    <search id="classes-filter-bar" class="block space-y-3">
        <div class="toolbar">
            <x-operations.search id="classes-search" />
            <x-operations.filter list="classes" name="status" :label="$t('table_status')" />
            <x-operations.filter list="classes" name="sort" :label="$common('sort')" :options="collect(['newest', 'oldest', 'title', 'instructor', 'start_date', 'start_time', 'spots', 'status'])->mapWithKeys(fn ($sort) => [$sort => $t('sorts.' . $sort)])" />
            <button type="button" data-filters-toggle aria-expanded="false" aria-controls="classes-filters" class="btn">{{ $common('filters') }}</button>
            <button type="button" data-filters-reset hidden class="btn btn-quiet">{{ $common('reset') }}</button>
        </div>
        <div id="classes-filters" hidden class="card toolbar">
            <x-operations.filter list="classes" name="instructor_id" :label="$t('instructor')" />
            <x-operations.filter list="classes" name="category_id" :label="$t('category')" />
            <x-operations.filter list="classes" name="deleted" :label="$common('deleted_filter')" :options="['active' => $common('active'), 'deleted' => $common('deleted'), 'all' => $common('all')]" />
            <x-operations.filter list="classes" name="upcoming" :label="$t('upcoming_filter')" :options="['' => $t('upcoming_any'), 'yes' => $t('upcoming_yes'), 'no' => $t('upcoming_no')]" />
        </div>
    </search>
    <x-operations.list name="classes" :title="$t('title')" :columns="array_map(fn (string $column) => $t('table_' . $column), ['class', 'schedule', 'capacity', 'status'])">
        <x-slot:before><div id="classes-bulk"></div></x-slot:before>
    </x-operations.list>
</div>
