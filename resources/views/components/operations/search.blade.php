{{-- The search of a list. Goes in a .toolbar, first. --}}
@props(['id', 'label' => __('dashboard.operations_ui.records.search'), 'placeholder' => null])
<div data-search>
    <label for="{{ $id }}" class="label">{{ $label }}</label>
    <input id="{{ $id }}" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto" @if ($placeholder) placeholder="{{ $placeholder }}" @endif class="input">
</div>
