{{-- One labelled input of a form that the server validates and draws again: sign-in, account, a class's capacity. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'required' => true])
@php($described = collect([$hint ? "{$name}-hint" : null, $errors->has($name) ? "{$name}-error" : null])->filter()->join(' '))
<div>
    <label for="{{ $name }}" class="label">{{ $label }}</label>
    <div class="relative">
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" maxlength="255"
            @if ($type !== 'password') value="{{ old($name, $value ?? '') }}" @endif
            @if ($type === 'email') spellcheck="false" dir="ltr" @endif
            @required($required) @if ($errors->has($name)) aria-invalid="true" @endif
            @if ($described !== '') aria-describedby="{{ $described }}" @endif
            {{ $attributes->class(['input', 'pe-20' => $type === 'password']) }}>
        @if ($type === 'password')
            <button type="button" data-password-toggle="{{ $name }}" aria-pressed="false" aria-label="{{ __('dashboard.operations_ui.auth.show_password') }}: {{ $label }}" hidden
                class="link absolute inset-y-0 end-0 px-4 text-sm">{{ __('dashboard.operations_ui.auth.show') }}</button>
        @endif
    </div>
    @if ($hint)
        <p id="{{ $name }}-hint" class="hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" class="field-error">{{ $message }}</p>
    @enderror
</div>
