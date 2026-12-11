<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WaitlistEntries\Tables;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Models\ClassSession;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistOfferService;
use App\Services\Waitlist\WaitlistService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class WaitlistEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('user.fullname')->label(__('dashboard.resources.waitlist_entries.fields.client'))->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('user', fn (Builder $user) => $user->where('fullname', 'like', "%{$search}%")->orWhere('phone_number', 'like', "%{$search}%"))),
            TextColumn::make('classSession.class.title')->label(__('dashboard.resources.waitlist_entries.fields.class'))->state(fn (WaitlistEntry $record): string => (string) $record->classSession?->class?->getTranslation('title', app()->getLocale(), false))->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('classSession.class', fn (Builder $class) => $class->where('title->en', 'like', "%{$search}%")->orWhere('title->ar', 'like', "%{$search}%"))),
            TextColumn::make('classSession.date')->label(__('dashboard.resources.waitlist_entries.fields.date'))->date()->sortable(),
            TextColumn::make('status')->label(__('dashboard.resources.waitlist_entries.fields.status'))->badge()->formatStateUsing(fn (WaitlistEntryStatusEnum $state): string => $state->getLabel()),
            TextColumn::make('joined_at')->label(__('dashboard.resources.waitlist_entries.fields.joined'))->dateTime()->sortable(),
            TextColumn::make('pendingOffer.expires_at')->label(__('dashboard.resources.waitlist_entries.fields.offer_expires'))->dateTime()->placeholder('—'),
        ])->filters([
            SelectFilter::make('status')->options(collect(WaitlistEntryStatusEnum::cases())->mapWithKeys(fn (WaitlistEntryStatusEnum $state): array => [$state->value => $state->getLabel()]))->multiple(),
            TernaryFilter::make('live')->label(__('dashboard.resources.waitlist_entries.fields.live_history'))->queries(true: fn (Builder $query) => $query->live(), false: fn (Builder $query) => $query->closed(), blank: fn (Builder $query) => $query),
            SelectFilter::make('class_session_id')->label(__('dashboard.resources.waitlist_entries.fields.class'))->options(fn (): array => ClassSession::query()->with('class')->latest('date')->limit(200)->get()->mapWithKeys(fn (ClassSession $session): array => [$session->id => ($session->class?->getTranslation('title', app()->getLocale(), false) ?? '—') . ' · ' . $session->date?->format('Y-m-d')])->all())->searchable(),
            TernaryFilter::make('added_by_admin_id')->label(__('dashboard.resources.waitlist_entries.fields.added_by_staff'))->queries(true: fn (Builder $query) => $query->whereNotNull('added_by_admin_id'), false: fn (Builder $query) => $query->whereNull('added_by_admin_id')),
            TernaryFilter::make('pending_offer')->label(__('dashboard.resources.waitlist_entries.fields.has_offer'))->queries(true: fn (Builder $query) => $query->whereHas('pendingOffer'), false: fn (Builder $query) => $query->whereDoesntHave('pendingOffer')),
            TernaryFilter::make('urgent_vacancy')->label(__('dashboard.resources.waitlist_entries.fields.urgent'))->queries(true: fn (Builder $query) => $query->whereHas('classSession.waitlistVacancies', fn (Builder $vacancy) => $vacancy->open()->where('mode', 'urgent')), false: fn (Builder $query) => $query->whereDoesntHave('classSession.waitlistVacancies', fn (Builder $vacancy) => $vacancy->open()->where('mode', 'urgent'))),
        ])->recordActions([
            ViewAction::make(),
            Action::make('remove')->label(__('dashboard.resources.waitlist_entries.actions.remove'))->color('danger')->requiresConfirmation()->visible(fn (WaitlistEntry $record): bool => $record->isLive())->action(fn (WaitlistEntry $record) => app(WaitlistService::class)->removeByAdmin((int) $record->class_session_id, (int) $record->id, auth()->user())),
            Action::make('assign')->label(__('dashboard.resources.waitlist_entries.actions.assign'))->color('primary')->visible(fn (WaitlistEntry $record): bool => $record->isLive() && (int) $record->classSession?->available_spots > 0)->action(fn (WaitlistEntry $record) => app(WaitlistOfferService::class)->assignByAdmin((int) $record->class_session_id, (int) $record->id, auth()->user())),
        ])->defaultSort('joined_at', 'desc');
    }
}
