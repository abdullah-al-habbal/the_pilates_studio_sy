@extends('layouts.operations')

@section('content')
    @php
        $t = fn (string $key, array $replace = []) => __("dashboard.operations_ui.classes.{$key}", $replace);
        $common = fn (string $key) => __("dashboard.operations_ui.records.{$key}");
        $locale = app()->getLocale();
        $text = fn ($model, string $field) => $model?->getTranslation($field, $locale, false) ?: $model?->getTranslation($field, 'en');
        $date = fn ($day) => \App\Support\Time\StudioTime::dateText($day);
        $time = fn (string $from, string $to) => \App\Support\Time\StudioTime::range($from, $to);
        $about = $text($class, 'about');
        $schedule = $class->hasWeekdaySchedule()
            ? collect($class->weekdayCases())->map(fn ($day) => $day->getLabel())->join(', ')
            : $text($class->recurrencePattern, 'label');
        $upcoming = $class->sessions()->whereDate('date', '>=', \App\Support\Time\StudioTime::now()->toDateString())->where('status', \App\Enums\ClassSessionStatusEnum::SCHEDULED->value)->count();
        $active = $class->status->value === 'active';
    @endphp
    <div id="class-detail" data-class-id="{{ $class->id }}"
        data-session-statuses="{{ json_encode(collect(\App\Enums\ClassSessionStatusEnum::options())->map(fn (string $label, string $value) => compact('value', 'label'))->values()) }}"
        data-new-session="{{ json_encode(['total_spots' => $class->total_spots, 'start_time' => $class->start_time, 'end_time' => $class->end_time, 'status' => \App\Enums\ClassSessionStatusEnum::SCHEDULED->value]) }}"
        class="mx-auto max-w-7xl space-y-4">
        <x-operations.page-header :title="$text($class, 'title')" :description="$text($class->category, 'name')" :back="route('admin.operations.index') . '#classes'" :back-label="$t('title')">
            @if ($class->trashed())
                <button type="button" data-do="restore" class="btn btn-primary">{{ $common('restore') }}</button>
            @else
                <button type="button" data-do="edit" class="btn btn-primary">{{ $common('edit') }}</button>
                <button type="button" data-do="status" data-status="{{ $active ? 'inactive' : 'active' }}" class="btn">{{ $t($active ? 'deactivate' : 'activate') }}</button>
                <button type="button" data-do="delete" class="btn btn-danger">{{ $common('delete') }}</button>
            @endif
        </x-operations.page-header>

        <x-operations.tiles :tiles="[
            [$t('category'), $text($class->category, 'name') ?: '—'],
            [$t('instructor'), $text($class->instructor, 'name') ?: $t('no_instructor')],
            [$t('capacity'), $class->total_spots . ' ' . $t('spots')],
            [$t('bookings'), $class->reserved_seats_count],
            [$t('duration'), (int) $class->duration_minutes],
            [$t('upcoming_count'), $upcoming],
            [$t('past_count'), max(0, $sessions->total() - $upcoming)],
        ]" />

        <div class="card space-y-1">
            <h3 class="section-title">{{ $t('schedule') }}</h3>
            <p>{{ $schedule ?: '—' }}</p>
            <p class="text-sm text-muted">{{ $date($class->start_date) }} – {{ $date($class->end_date) }} · <bdi>{{ $time($class->start_time, $class->end_time) }}</bdi></p>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-2">
                @if ($upcoming > 0 && ! $class->trashed())
                    <button type="button" data-do="capacity" data-hint="{{ $t('apply_capacity_hint', ['count' => $upcoming]) }}" class="btn">{{ $t('apply_capacity') }}</button>
                @endif
                <a href="{{ route('admin.operations.index') }}#booking-sessions/class={{ $class->id }}" class="link link-onward min-h-11">{{ $t('booked_seats') }}</a>
            </div>
        </div>

        @if (filled($about))
            <x-operations.fold key="class.about" :title="$t('about')">
                @if ($about === strip_tags($about))
                    <p class="whitespace-pre-line text-muted">{{ $about }}</p>
                @else
                    <div class="prose text-muted">{!! \App\Support\Html\SafeHtml::clean($about) !!}</div>
                @endif
            </x-operations.fold>
        @endif

        <x-operations.fold key="class.photos" :title="$t('images')" :count="$class->images->count()"><div class="space-y-4">
            <ul class="grid grid-cols-2 gap-4 empty:hidden sm:grid-cols-3 lg:grid-cols-4">@foreach ($class->images as $image)
                <li class="space-y-2">
                    <img src="{{ $image->image_url }}" alt="" loading="lazy" class="aspect-square w-full rounded-xl bg-sunken object-cover">
                    @unless ($class->trashed())
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($image->is_primary)
                                <span class="badge" data-tone="success">{{ $t('primary_image') }}</span>
                            @else
                                <button type="button" data-do="photo-main" data-id="{{ $image->id }}" class="btn btn-sm">{{ $t('set_primary') }}</button>
                            @endif
                            <button type="button" data-do="photo-delete" data-id="{{ $image->id }}" class="btn btn-sm btn-danger">{{ $common('delete') }}</button>
                        </div>
                    @endunless
                </li>
            @endforeach</ul>
            @unless ($class->trashed())
                <label class="label">{{ $t('add_image') }}
                    <input type="file" data-image-upload data-first="{{ $class->images->isEmpty() ? 1 : 0 }}" accept="image/jpeg,image/png,image/webp" class="input">
                </label>
            @endunless
        </div></x-operations.fold>

        <div class="card card-flush">
            <div class="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-5">
                <div>
                    <h3 class="section-title">{{ $t('sessions_title') }}</h3>
                    <p class="text-sm text-muted">{{ $sessions->total() }} {{ $t('sessions') }}</p>
                </div>
                @unless ($class->trashed())
                    <button type="button" data-do="session-add" class="btn btn-primary">{{ $t('add_session') }}</button>
                @endunless
            </div>
            <div class="table-box">
                <table class="data-table">
                    <caption class="sr-only">{{ $t('sessions_title') }}</caption>
                    <thead>
                        <tr>
                            @foreach (['date', 'time', 'capacity', 'bookings', 'status'] as $column)
                                <th scope="col">{{ $t($column) }}</th>
                            @endforeach
                            <th scope="col" class="cell-end">{{ $common('actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sessions as $session)
                            <tr>
                                <td class="cell-name font-semibold">{{ $date($session->date) }}</td>
                                <td data-label="{{ $t('time') }}"><bdi>{{ $time($session->start_time, $session->end_time) }}</bdi></td>
                                <td data-label="{{ $t('capacity') }}">{{ $session->total_spots }}</td>
                                <td data-label="{{ $t('bookings') }}">{{ $session->reserved_seats_count }}</td>
                                <td data-label="{{ $t('status') }}"><span class="badge" data-tone="{{ $session->status->value === 'scheduled' ? 'success' : 'muted' }}">{{ $session->status->getLabel() }}</span></td>
                                <td class="cell-end">
                                    @if ($class->trashed())
                                        —
                                    @elseif ($session->booking_sessions_count)
                                        <span class="text-sm text-muted">{{ $t('has_bookings') }}</span>
                                    @else
                                        <span class="inline-flex gap-2">
                                            <button type="button" data-do="session-edit" data-id="{{ $session->id }}" data-session="{{ json_encode(['id' => $session->id, 'date' => $session->date->toDateString(), 'start_time' => $session->start_time, 'end_time' => $session->end_time, 'total_spots' => $session->total_spots, 'status' => $session->status->value]) }}" class="btn btn-sm">{{ $common('edit') }}</button>
                                            <button type="button" data-do="session-delete" data-id="{{ $session->id }}" class="btn btn-sm btn-danger">{{ $common('delete') }}</button>
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6">{{ $t('no_sessions') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($sessions->hasPages())
                <nav aria-label="{{ $common('pages') }}" class="pager border-t border-line p-4">
                    @if ($sessions->previousPageUrl()) <a href="{{ $sessions->previousPageUrl() }}" rel="prev" class="btn">{{ $common('previous') }}</a> @endif
                    <span class="tabular-nums">{{ __('dashboard.operations_ui.records.page_of', ['page' => $sessions->currentPage(), 'total' => $sessions->lastPage()]) }}</span>
                    @if ($sessions->nextPageUrl()) <a href="{{ $sessions->nextPageUrl() }}" rel="next" class="btn">{{ $common('next') }}</a> @endif
                </nav>
            @endif
        </div>
    </div>

@endsection
