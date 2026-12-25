{{-- Filled by public/js/operations/modules/notifications.js --}}
@php($t = fn (string $key) => __("dashboard.operations_ui.notifications.{$key}"))
<div class="space-y-4">
    <x-operations.page-header :title="$t('title')" :description="$t('description')" />
    <div class="grid items-start gap-4 @4xl:grid-cols-2">
        <form id="notification-form" novalidate class="card space-y-4">
            <h3 class="section-title">{{ $t('compose_title') }}</h3>
            <div data-alert role="alert"></div>
            <div>
                <label for="notif-title" class="label">{{ __('dashboard.notifications.field_title') }}</label>
                <input id="notif-title" name="title" data-name="title" required maxlength="255" dir="auto" placeholder="{{ $t('title_placeholder') }}" aria-describedby="notif-error-title" class="input">
                <p id="notif-error-title" data-error-for="title" class="field-error"></p>
                <p class="hint text-end"><span data-count-for="title">0</span>/255</p>
            </div>
            <div>
                <label for="notif-body" class="label">{{ $t('field_body') }}</label>
                <textarea id="notif-body" name="body" data-name="body" required rows="4" maxlength="1000" dir="auto" placeholder="{{ $t('body_placeholder') }}" aria-describedby="notif-error-body" class="input"></textarea>
                <p id="notif-error-body" data-error-for="body" class="field-error"></p>
                <p class="hint text-end"><span data-count-for="body">0</span>/1000</p>
            </div>
            <fieldset>
                <legend class="label">{{ $t('target_audience') }}</legend>
                <div class="grid gap-3 @lg:grid-cols-2">
                    @foreach (['all', 'specific'] as $target)
                        <label class="check-card">
                            <input type="radio" name="target" value="{{ $target }}" @checked($target === 'all') class="check">
                            <span><b>{{ $t("{$target}_users") }}</b><span class="hint block">{{ $t("{$target}_users_desc") }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div id="notif-user-picker" hidden class="space-y-3">
                <div>
                    <label for="notif-user-search" class="label">{{ $t('specific_users') }}</label>
                    <div id="notif-user-field"></div>
                    <p id="notif-error-user_ids" data-error-for="user_ids" class="field-error"></p>
                </div>
                <div id="notif-selected-users" aria-live="polite" class="flex min-h-9 flex-wrap items-center gap-2"></div>
            </div>
            <button type="submit" class="btn btn-primary w-full">{{ $t('send_button') }}</button>
        </form>

        <div class="card space-y-4">
            <h3 class="section-title">{{ $t('dispatch_results') }}</h3>
            <div id="notif-results-panel" role="status"><p class="empty">{{ $t('no_dispatch') }}</p></div>
            <ul id="notif-history" class="max-h-64 space-y-2 overflow-y-auto"></ul>
        </div>
    </div>
</div>
