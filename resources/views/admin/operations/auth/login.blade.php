{{-- resources/views/admin/operations/auth/login.blade.php --}}
@extends('layouts.operations-guest')

@section('title', __('dashboard.operations_ui.auth.sign_in'))

@section('content')
    <div class="glass-card mx-auto w-full max-w-md rounded-2xl p-6 shadow-xl sm:p-8">
        <h2 class="text-2xl font-bold tracking-tight">{{ __('dashboard.operations_ui.auth.sign_in') }}</h2>
        <p class="mt-1 text-slate-600 dark:text-slate-400">{{ __('dashboard.operations_ui.auth.intro') }}</p>

        <form id="login-form" method="POST" action="{{ route('admin.login') }}" class="mt-6 space-y-5">
            @csrf
            @include('admin.operations.auth._field', ['name' => 'email', 'label' => __('dashboard.operations_ui.auth.email'), 'type' => 'email', 'autocomplete' => 'username'])
            @include('admin.operations.auth._field', ['name' => 'password', 'label' => __('dashboard.operations_ui.auth.password'), 'type' => 'password', 'autocomplete' => 'current-password'])
            <label class="flex min-h-11 w-fit items-center gap-3 text-sm font-medium">
                <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="size-5 accent-primary-600">
                {{ __('dashboard.operations_ui.auth.remember') }}
            </label>
            <button type="submit" class="min-h-12 w-full rounded-xl bg-primary-700 px-4 font-bold text-white transition-colors hover:bg-primary-800">{{ __('dashboard.operations_ui.auth.sign_in') }}</button>
        </form>
    </div>
@endsection
