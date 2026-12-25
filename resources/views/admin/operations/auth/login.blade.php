@extends('layouts.operations-guest')

@section('title', __('dashboard.operations_ui.auth.sign_in'))

@section('content')
    <div class="card mx-auto w-full max-w-md space-y-6 p-6! sm:p-8!">
        <x-operations.page-header :title="__('dashboard.operations_ui.auth.sign_in')" :description="__('dashboard.operations_ui.auth.intro')" />
        <form id="login-form" data-keep-place method="POST" action="{{ route('admin.login') }}" class="space-y-4">
            @csrf
            <x-operations.field name="email" :label="__('dashboard.operations_ui.auth.email')" type="email" autocomplete="username" />
            <x-operations.field name="password" :label="__('dashboard.operations_ui.auth.password')" type="password" autocomplete="current-password" />
            <label class="check-row w-fit">
                <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="check">
                {{ __('dashboard.operations_ui.auth.remember') }}
            </label>
            <button type="submit" class="btn btn-primary w-full">{{ __('dashboard.operations_ui.auth.sign_in') }}</button>
        </form>
    </div>
@endsection
