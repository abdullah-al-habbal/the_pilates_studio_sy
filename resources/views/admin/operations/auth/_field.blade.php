{{-- resources/views/admin/operations/auth/_field.blade.php: one labelled input. $name, $label, $type, $autocomplete; optional $value, $hint, $required. --}}
@php($described = collect([isset($hint) ? "{$name}-hint" : null, $errors->has($name) ? "{$name}-error" : null])->filter()->join(' '))
<div>
    <label for="{{ $name }}" class="text-sm font-semibold">{{ $label }}</label>
    <div class="relative">
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $autocomplete }}" maxlength="255"
            @if ($type !== 'password') value="{{ old($name, $value ?? '') }}" @endif
            @if ($type === 'email') spellcheck="false" dir="ltr" @endif
            @required($required ?? true) @if ($errors->has($name)) aria-invalid="true" @endif
            @if ($described !== '') aria-describedby="{{ $described }}" @endif
            class="field min-h-12 text-base {{ $type === 'password' ? 'pe-20' : '' }} {{ $errors->has($name) ? 'border-rose-600!' : '' }}">
        @if ($type === 'password')
            <button type="button" data-password-toggle="{{ $name }}" aria-pressed="false" aria-label="{{ __('dashboard.operations_ui.auth.show_password') }}: {{ $label }}" hidden
                class="absolute bottom-0 end-0 h-12 rounded-xl px-4 text-sm font-medium text-primary-700 dark:text-primary-400">{{ __('dashboard.operations_ui.auth.show') }}</button>
        @endif
    </div>
    @isset($hint)
        <p id="{{ $name }}-hint" class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endisset
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-400">{{ $message }}</p>
    @enderror
</div>
