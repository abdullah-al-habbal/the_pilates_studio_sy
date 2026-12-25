{{-- The languages come from the `languages` table, like SetLocaleMiddleware, which only honours an active one. --}}
@php($languages = app(\App\Services\Language\LanguageService::class)->getActiveLanguages())
@if ($languages->count() > 1)
    <x-operations.menu :label="__('dashboard.operations_ui.header.language')" icon="language">
        <x-slot:button><span class="uppercase">{{ app()->getLocale() }}</span></x-slot:button>
        @foreach ($languages as $language)
            <a href="{{ route('locale.switch', $language->code) }}" data-keep-place class="menu-item" @if ($language->code === app()->getLocale()) aria-current="true" @endif>
                {{ $language->name }}
                @if ($language->code === app()->getLocale()) <span aria-hidden="true">&check;</span> @endif
            </a>
        @endforeach
    </x-operations.menu>
@endif
