{{-- One choice above a list: a filter or the sorting ($name, as the server calls it). $options is value => text; leave it out when script fills it. --}}
@props(['list', 'name', 'label', 'options' => []])
<div data-filter-field>
    <label for="{{ $list }}-{{ $name }}" class="label">{{ $label }}</label>
    <select id="{{ $list }}-{{ $name }}" data-control="{{ $name }}" class="input">
        @foreach ($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
</div>
