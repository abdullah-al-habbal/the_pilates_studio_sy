{{-- resources/views/admin/operations/auth/profile.blade.php --}}
@extends('layouts.operations')

@section('content')
    <div class="mx-auto max-w-2xl space-y-6">
        <div>
            <a href="{{ route('admin.operations.index') }}" class="text-sm font-semibold text-primary-700 hover:underline dark:text-primary-400">{{ __('dashboard.navigation.groups.operations') }}</a>
            <h2 class="mt-2 text-3xl font-bold tracking-tight">{{ __('dashboard.operations_ui.profile.title') }}</h2>
        </div>

        @if (session('status'))
            <p role="status" class="rounded-xl bg-emerald-100 px-4 py-3 font-medium text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200">{{ session('status') }}</p>
        @endif
        @error('form')
            <p role="alert" class="rounded-xl bg-rose-100 px-4 py-3 font-medium text-rose-900 dark:bg-rose-900/40 dark:text-rose-200">{{ $message }}</p>
        @enderror

        <form id="profile-form" method="POST" action="{{ route('admin.profile.update') }}" class="glass-card space-y-5 rounded-2xl p-6">
            @csrf
            @method('PUT')
            @include('admin.operations.auth._field', ['name' => 'fullname', 'label' => __('dashboard.operations_ui.profile.fullname'), 'type' => 'text', 'autocomplete' => 'name', 'value' => $user->fullname])
            @include('admin.operations.auth._field', ['name' => 'email', 'label' => __('dashboard.operations_ui.auth.email'), 'type' => 'email', 'autocomplete' => 'username', 'value' => $user->email])

            <fieldset class="space-y-5 border-t border-slate-200 pt-5 dark:border-slate-800">
                <legend class="float-start mb-5 w-full text-lg font-bold">{{ __('dashboard.operations_ui.profile.password_section') }}</legend>
                <div class="clear-both">
                    @include('admin.operations.auth._field', ['name' => 'password', 'label' => __('dashboard.operations_ui.profile.new_password'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => false, 'hint' => __('dashboard.operations_ui.profile.new_password_hint')])
                </div>
                @include('admin.operations.auth._field', ['name' => 'password_confirmation', 'label' => __('dashboard.operations_ui.profile.confirm_password'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => false])
            </fieldset>

            <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
                @include('admin.operations.auth._field', ['name' => 'current_password', 'label' => __('dashboard.operations_ui.profile.current_password'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => false, 'hint' => __('dashboard.operations_ui.profile.current_password_hint')])
            </div>
            <button type="submit" class="min-h-12 rounded-xl bg-primary-700 px-6 font-bold text-white transition-colors hover:bg-primary-800">{{ __('dashboard.operations_ui.profile.save') }}</button>
        </form>
    </div>
@endsection
