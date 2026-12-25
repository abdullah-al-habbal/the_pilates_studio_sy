@extends('layouts.operations')

@section('content')
    @php
        $locale = app()->getLocale();
        $title = $class->getTranslation('title', $locale, false) ?: $class->getTranslation('title', 'en');
        $isWeekdaySchedule = $class->hasWeekdaySchedule();
        $scheduleLabel = $isWeekdaySchedule
            ? collect($class->weekdayCases())->map(fn ($day) => $day->getLabel())->join(', ')
            : ($class->recurrencePattern?->getTranslation('label', $locale, false) ?: $class->recurrencePattern?->getTranslation('label', 'en'));
    @endphp

    @php($t = fn (string $key) => __("dashboard.operations_ui.classes.{$key}"))
    <div id="class-detail" data-class-id="{{ $class->id }}" class="mx-auto max-w-7xl space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('admin.operations.index') }}#classes" class="inline-flex min-h-9 items-center text-sm font-semibold text-primary-600 hover:text-primary-700">← {{ __('dashboard.operations_ui.classes.title') }}</a>
                <h2 class="mt-2 text-3xl font-bold tracking-tight">{{ $title }}</h2>
                <p class="mt-1 text-slate-500">{{ $class->category?->getTranslation('name', $locale, false) ?: $class->category?->getTranslation('name', 'en') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($class->trashed())
                    <button type="button" data-detail-class-action="restore" data-class-id="{{ $class->id }}" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white">{{ $t('restore') }}</button>
                @else
                    <a href="{{ route('admin.operations.classes.edit-page', $class) }}" class="rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700">{{ __('dashboard.operations_ui.classes.edit') }}</a>
                    <button type="button" data-detail-class-action="status" data-class-id="{{ $class->id }}" data-status="{{ $class->status->value === 'active' ? 'inactive' : 'active' }}" class="rounded-xl border border-amber-300 px-4 py-2.5 text-sm font-bold text-amber-700 hover:bg-amber-50">{{ $class->status->value === 'active' ? __('dashboard.operations_ui.classes.deactivate') : __('dashboard.operations_ui.classes.activate') }}</button>
                    <button type="button" data-detail-class-action="delete" data-class-id="{{ $class->id }}" class="rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-rose-700">{{ __('dashboard.operations_ui.classes.delete') }}</button>
                @endif
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <div class="glass-card rounded-2xl p-5"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('dashboard.operations_ui.classes.category') }}</p><p class="mt-2 font-bold">{{ $class->category?->getTranslation('name', $locale, false) ?: $class->category?->getTranslation('name', 'en') ?: '—' }}</p></div>
            <div class="glass-card rounded-2xl p-5"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('dashboard.operations_ui.classes.instructor') }}</p><p class="mt-2 font-bold">{{ $class->instructor?->getTranslation('name', $locale, false) ?: $class->instructor?->getTranslation('name', 'en') ?: __('dashboard.operations_ui.classes.no_instructor') }}</p></div>
            <div class="glass-card rounded-2xl p-5"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('dashboard.operations_ui.classes.capacity') }}</p><p class="mt-2 font-bold">{{ $class->total_spots }} {{ __('dashboard.operations_ui.classes.spots') }}</p></div>
            <div class="glass-card rounded-2xl p-5"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('dashboard.operations_ui.classes.bookings') }}</p><p class="mt-2 font-bold">{{ $class->reserved_seats_count }}</p></div>
        </div>

        <div class="glass-card flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl p-6 text-sm">
            @php($upcoming = $class->sessions()->whereDate('date', '>=', \App\Support\Time\StudioTime::now()->toDateString())->where('status', \App\Enums\ClassSessionStatusEnum::SCHEDULED->value)->count())
            <span>{{ __('dashboard.operations_ui.classes.duration') }}: <b>{{ (int) $class->duration_minutes }}</b></span>
            <span>{{ __('dashboard.operations_ui.classes.upcoming_count') }}: <b>{{ $upcoming }}</b></span>
            <span>{{ __('dashboard.operations_ui.classes.past_count') }}: <b>{{ max(0, $sessions->total() - $upcoming) }}</b></span>
            @if($upcoming > 0 && ! $class->trashed())
                <details class="order-last w-full">
                    <summary class="cursor-pointer py-2 font-bold text-primary-600">{{ __('dashboard.operations_ui.classes.apply_capacity') }}</summary>
                    <form id="class-capacity-form" data-class-id="{{ $class->id }}" class="mt-3 grid gap-3 sm:max-w-md">
                        <p class="text-slate-500">{{ __('dashboard.operations_ui.classes.apply_capacity_hint', ['count' => $upcoming]) }}</p>
                        <label class="font-medium">{{ __('dashboard.operations_ui.classes.capacity') }}
                            <input type="number" name="capacity" min="1" max="999" value="{{ $class->total_spots }}" required class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base dark:border-slate-700 dark:bg-slate-900">
                        </label>
                        <label class="font-medium">{{ __('dashboard.operations_ui.classes.reason') }}
                            <textarea name="reason" rows="3" maxlength="500" required class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base dark:border-slate-700 dark:bg-slate-900"></textarea>
                        </label>
                        <button type="submit" class="rounded-xl bg-primary-600 px-4 py-2.5 font-bold text-white">{{ __('dashboard.operations_ui.classes.apply') }}</button>
                    </form>
                </details>
            @endif
            <a href="{{ route('admin.operations.index') }}#booking-sessions/class={{ $class->id }}" class="ms-auto inline-flex min-h-9 items-center font-bold text-primary-600">{{ __('dashboard.operations_ui.classes.booked_seats') }} →</a>
        </div>

        <div class="glass-card rounded-2xl p-6">
            <h3 class="text-lg font-bold">{{ __('dashboard.operations_ui.classes.schedule') }}</h3>
            <p class="mt-2 text-slate-600 dark:text-slate-300">{{ $scheduleLabel ?: '—' }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $class->start_date?->toDateString() }} – {{ $class->end_date?->toDateString() }} · {{ \Carbon\Carbon::parse($class->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($class->end_time)->format('g:i A') }}</p>
        </div>

        @if(filled($class->getTranslation('about', $locale, false) ?: $class->getTranslation('about', 'en')))
            <div class="glass-card rounded-2xl p-6">
                <h3 class="text-lg font-bold">{{ $t('about') }}</h3>
                @php($about = $class->getTranslation('about', $locale, false) ?: $class->getTranslation('about', 'en'))
                <div class="ops-prose mt-3 text-slate-600 dark:text-slate-300 {{ $about === strip_tags($about) ? 'whitespace-pre-line' : '' }}">{!! $about === strip_tags($about) ? e($about) : \App\Support\Html\SafeHtml::clean($about) !!}</div>
            </div>
        @endif

        <div class="glass-card rounded-2xl p-6">
            <h3 class="text-lg font-bold">{{ $t('images') }}</h3>
            <ul class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                @foreach($class->images as $image)
                    <li class="space-y-2">
                        <img src="{{ $image->image_url }}" alt="" class="aspect-square w-full rounded-xl object-cover shadow-sm">
                        @unless($class->trashed())
                            <div class="flex flex-wrap gap-2 text-sm">
                                @if($image->is_primary)
                                    <span class="rounded-lg bg-emerald-100 px-3 py-2 font-bold text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200">{{ $t('primary_image') }}</span>
                                @else
                                    <button type="button" data-image-primary="{{ $image->id }}" class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700">{{ $t('set_primary') }}</button>
                                @endif
                                <button type="button" data-image-delete="{{ $image->id }}" class="rounded-lg border border-rose-300 px-3 py-2 text-rose-700 dark:text-rose-400">{{ $t('delete') }}</button>
                            </div>
                        @endunless
                    </li>
                @endforeach
            </ul>
            @unless($class->trashed())
                <label class="mt-4 block text-sm font-medium">{{ $t('add_image') }}
                    <input type="file" data-image-upload data-first="{{ $class->images->isEmpty() ? 1 : 0 }}" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-sm">
                </label>
            @endunless
        </div>

        <div class="glass-card overflow-hidden rounded-2xl">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-6 py-5 dark:border-slate-800">
                <div><h3 class="text-lg font-bold">{{ $t('sessions_title') }}</h3><p class="text-sm text-slate-500">{{ $sessions->total() }} {{ $t('sessions') }}</p></div>
                @unless($class->trashed())
                    <button type="button" data-session-add class="rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-primary-700">{{ $t('add_session') }}</button>
                @endunless
            </div>
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="{{ $t('sessions_title') }}">
                <table class="w-full min-w-[620px] text-start text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500 dark:bg-slate-800/50">
                        <tr>
                            @foreach(['date', 'time', 'capacity', 'bookings', 'status', 'table_actions'] as $column)
                                <th scope="col" class="px-4 py-4 text-start">{{ $t($column) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse($sessions as $session)
                            <tr>
                                <td class="px-4 py-3 font-semibold whitespace-nowrap">{{ $session->date->toDateString() }}</td>
                                <td class="px-4 py-3 whitespace-nowrap" dir="ltr">{{ \Carbon\Carbon::parse($session->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($session->end_time)->format('g:i A') }}</td>
                                <td class="px-4 py-3">{{ $session->total_spots }}</td>
                                <td class="px-4 py-3">{{ $session->reserved_seats_count }}</td>
                                <td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $session->status->getLabel() }}</span></td>
                                <td class="px-4 py-3">
                                    @if($class->trashed())
                                        —
                                    @elseif($session->booking_sessions_count)
                                        <span class="text-slate-500">{{ $t('has_bookings') }}</span>
                                    @else
                                        <div class="flex gap-2">
                                            <button type="button" data-session-edit="{{ json_encode(['id' => $session->id, 'date' => $session->date->toDateString(), 'start_time' => $session->start_time, 'end_time' => $session->end_time, 'total_spots' => $session->total_spots, 'status' => $session->status->value]) }}" class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700">{{ $t('edit') }}</button>
                                            <button type="button" data-session-delete="{{ $session->id }}" class="rounded-lg border border-rose-300 px-3 py-2 text-rose-700 dark:text-rose-400">{{ $t('delete') }}</button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-6 py-10 text-center text-slate-500">{{ $t('no_sessions') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($sessions->hasPages())
                <div class="border-t border-slate-200 px-6 py-4 dark:border-slate-800">{{ $sessions->links() }}</div>
            @endif
        </div>
    </div>

    <template id="class-session-template">
        <form class="grid gap-4 sm:grid-cols-2">
            <label>{{ $t('date') }}<input name="date" data-operations-picker="date" class="field" required></label>
            <label>{{ $t('capacity') }}<input name="total_spots" type="number" min="1" max="999" value="{{ $class->total_spots }}" class="field" required></label>
            <label>{{ $t('start_time') }}<input name="start_time" data-operations-picker="time" value="{{ $class->start_time }}" class="field" required></label>
            <label>{{ $t('end_time') }}<input name="end_time" data-operations-picker="time" value="{{ $class->end_time }}" class="field" required></label>
            <label>{{ $t('status') }}
                <select name="status" class="field">
                    @foreach(\App\Enums\ClassSessionStatusEnum::options() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="self-end rounded-xl bg-primary-600 px-4 py-2.5 font-bold text-white">{{ $t('save') }}</button>
        </form>
    </template>
@endsection
