@extends('layouts.operations')

@section('content')
    <div class="mx-auto max-w-2xl space-y-4">
        <x-operations.page-header :title="__('dashboard.operations_ui.profile.title')" :back="route('admin.operations.index')" :back-label="__('dashboard.navigation.groups.operations')" />

        @if (session('status'))
            <p role="status" data-tone="success" class="notice">{{ session('status') }}</p>
        @endif
        @error('form')
            <p role="alert" data-tone="danger" class="notice">{{ $message }}</p>
        @enderror

        <form id="profile-form" method="POST" action="{{ route('admin.profile.update') }}" class="card space-y-4">
            @csrf
            @method('PUT')
            <x-operations.field name="fullname" :label="__('dashboard.operations_ui.profile.fullname')" autocomplete="name" :value="$user->fullname" />
            <x-operations.field name="email" :label="__('dashboard.operations_ui.auth.email')" type="email" autocomplete="username" :value="$user->email" />
            <fieldset class="space-y-4 border-t border-line pt-4">
                <legend class="section-title float-start w-full">{{ __('dashboard.operations_ui.profile.password_section') }}</legend>
                <div class="clear-both pt-4">
                    <x-operations.field name="password" :label="__('dashboard.operations_ui.profile.new_password')" type="password" autocomplete="new-password" :required="false" :hint="__('dashboard.operations_ui.profile.new_password_hint')" />
                </div>
                <x-operations.field name="password_confirmation" :label="__('dashboard.operations_ui.profile.confirm_password')" type="password" autocomplete="new-password" :required="false" />
            </fieldset>
            <div class="border-t border-line pt-4">
                <x-operations.field name="current_password" :label="__('dashboard.operations_ui.profile.current_password')" type="password" autocomplete="current-password" :required="false" :hint="__('dashboard.operations_ui.profile.current_password_hint')" />
            </div>
            <div class="actions"><button type="submit" class="btn btn-primary">{{ __('dashboard.operations_ui.records.save') }}</button></div>
        </form>
    </div>
@endsection
