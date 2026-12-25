{{--
    Around the rows of a list: how many there are, the rows, the pages. $name starts the ids that shared/list.js looks
    for: {name}-summary, {name}-list and {name}-pages. With $columns the rows are a table, which gets one more column
    for the actions.
--}}
@props(['name', 'title', 'columns' => null, 'before' => null])
<p id="{{ $name }}-summary" role="status" class="text-sm text-muted"></p>
{{ $before }}
@if ($columns)
    <div class="card card-flush table-box">
        <table class="data-table">
            <caption class="sr-only">{{ $title }}</caption>
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th scope="col">{{ $column }}</th>
                    @endforeach
                    <th scope="col" class="cell-end">{{ __('dashboard.operations_ui.records.actions') }}</th>
                </tr>
            </thead>
            <tbody id="{{ $name }}-list" data-list></tbody>
        </table>
    </div>
@else
    <div id="{{ $name }}-list" data-list {{ $attributes }}></div>
@endif
<nav id="{{ $name }}-pages" aria-label="{{ __('dashboard.operations_ui.records.pages') }}" class="pager"></nav>
