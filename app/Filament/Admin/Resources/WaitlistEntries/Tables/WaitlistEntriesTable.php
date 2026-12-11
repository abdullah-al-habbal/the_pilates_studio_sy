<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WaitlistEntries\Tables;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Exceptions\WaitlistException;
use App\Models\ClassCategory;
use App\Models\ClassSession;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistOfferService;
use App\Services\Waitlist\WaitlistService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Throwable;

final class WaitlistEntriesTable
{
    private const string KEY = 'dashboard.resources.waitlist_entries.';

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.fullname')
                    ->label(__(self::KEY . 'fields.client'))
                    ->description(fn (WaitlistEntry $record): ?string => $record->user?->phone_number)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'user',
                        fn (Builder $user) => $user->where('fullname', 'like', "%{$search}%")->orWhere('phone_number', 'like', "%{$search}%"),
                    )),
                TextColumn::make('classSession.class.title')
                    ->label(__(self::KEY . 'fields.class'))
                    ->state(fn (WaitlistEntry $record): string => (string) $record->classSession?->class?->getTranslation('title', app()->getLocale(), false))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'classSession.class',
                        fn (Builder $class) => $class->where('title->en', 'like', "%{$search}%")->orWhere('title->ar', 'like', "%{$search}%"),
                    )),
                TextColumn::make('classSession.date')
                    ->label(__(self::KEY . 'fields.date'))
                    ->date()
                    ->description(fn (WaitlistEntry $record): ?string => $record->classSession?->start_time !== null ? substr((string) $record->classSession->start_time, 0, 5) : null),
                TextColumn::make('status')
                    ->label(__(self::KEY . 'fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (WaitlistEntryStatusEnum $state): string => $state->getLabel())
                    ->color(fn (WaitlistEntryStatusEnum $state): string => match (true) {
                        $state === WaitlistEntryStatusEnum::OFFERED => 'warning',
                        $state->isLive() => 'info',
                        in_array($state, [WaitlistEntryStatusEnum::BOOKED, WaitlistEntryStatusEnum::BOOKED_BY_ADMIN, WaitlistEntryStatusEnum::BOOKED_DIRECTLY], true) => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('joined_at')->label(__(self::KEY . 'fields.joined'))->dateTime()->sortable(),
                TextColumn::make('pendingOffer.expires_at')->label(__(self::KEY . 'fields.offer_expires'))->dateTime()->placeholder('—'),
                TextColumn::make('resolved_at')->label(__(self::KEY . 'fields.resolved'))->dateTime()->placeholder('—')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__(self::KEY . 'fields.status'))
                    ->options(collect(WaitlistEntryStatusEnum::cases())->mapWithKeys(fn (WaitlistEntryStatusEnum $state): array => [$state->value => $state->getLabel()])->all())
                    ->multiple(),
                TernaryFilter::make('live')
                    ->label(__(self::KEY . 'fields.live_history'))
                    ->queries(
                        true: fn (Builder $query) => $query->live(),
                        false: fn (Builder $query) => $query->closed(),
                        blank: fn (Builder $query) => $query,
                    ),
                SelectFilter::make('class_session_id')
                    ->label(__(self::KEY . 'fields.class'))
                    ->options(fn (): array => ClassSession::query()
                        ->with('class')
                        ->whereHas('waitlistEntries')
                        ->latest('date')
                        ->limit(200)
                        ->get()
                        ->mapWithKeys(fn (ClassSession $session): array => [
                            $session->id => ($session->class?->getTranslation('title', app()->getLocale(), false) ?? '—')
                                . ' · ' . $session->date?->format('Y-m-d') . ' ' . substr((string) $session->start_time, 0, 5),
                        ])
                        ->all())
                    ->searchable(),
                SelectFilter::make('category')
                    ->label(__(self::KEY . 'fields.category'))
                    ->options(fn (): array => ClassCategory::query()->get()->mapWithKeys(fn (ClassCategory $category): array => [
                        $category->id => (string) $category->getTranslation('name', app()->getLocale(), false),
                    ])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('classSession.class', fn (Builder $class) => $class->where('class_category_id', $data['value']))
                        : $query),
                Filter::make('session_date')
                    ->schema([
                        DatePicker::make('from')->label(__(self::KEY . 'fields.date_from')),
                        DatePicker::make('until')->label(__(self::KEY . 'fields.date_to')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereHas('classSession', fn (Builder $s) => $s->whereDate('date', '>=', $date)))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereHas('classSession', fn (Builder $s) => $s->whereDate('date', '<=', $date)))),
                TernaryFilter::make('added_by_admin_id')
                    ->label(__(self::KEY . 'fields.added_by_staff'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('added_by_admin_id'),
                        false: fn (Builder $query) => $query->whereNull('added_by_admin_id'),
                    ),
                TernaryFilter::make('pending_offer')
                    ->label(__(self::KEY . 'fields.has_offer'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('pendingOffer'),
                        false: fn (Builder $query) => $query->whereDoesntHave('pendingOffer'),
                    ),
                TernaryFilter::make('urgent_vacancy')
                    ->label(__(self::KEY . 'fields.urgent'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('classSession.waitlistVacancies', fn (Builder $vacancy) => $vacancy->open()->where('mode', 'urgent')),
                        false: fn (Builder $query) => $query->whereDoesntHave('classSession.waitlistVacancies', fn (Builder $vacancy) => $vacancy->open()->where('mode', 'urgent')),
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('remove')
                    ->label(__(self::KEY . 'actions.remove'))
                    ->icon('heroicon-o-user-minus')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('waitlist.admin.remove_confirm'))
                    ->visible(fn (WaitlistEntry $record): bool => $record->isLive())
                    ->action(self::guarded('remove', function (WaitlistEntry $record): void {
                        app(WaitlistService::class)->removeByAdmin((int) $record->class_session_id, (int) $record->id, auth()->user());
                        Notification::make()->success()->title(__(self::KEY . 'actions.removed'))->send();
                    })),
                Action::make('assign')
                    ->label(__(self::KEY . 'actions.assign'))
                    ->icon('heroicon-o-ticket')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalDescription(__('waitlist.admin.assign_confirm'))
                    ->visible(fn (WaitlistEntry $record): bool => $record->isLive() && $record->classSession !== null && $record->classSession->available_spots > 0)
                    ->action(self::guarded('assign', function (WaitlistEntry $record): void {
                        app(WaitlistOfferService::class)->assignByAdmin((int) $record->class_session_id, (int) $record->id, auth()->user());
                        Notification::make()->success()->title(__('waitlist.admin.assigned'))->send();
                    })),
            ])
            ->defaultSort('joined_at', 'desc');
    }

    private static function guarded(string $operation, Closure $action): Closure
    {
        return static function (WaitlistEntry $record) use ($operation, $action): void {
            try {
                $action($record);
            } catch (WaitlistException $e) {
                $key = 'waitlist.admin.errors.' . $e->errorCode->value;
                Notification::make()->danger()->title(! $e->hasCustomMessage && Lang::has($key) ? __($key) : $e->getMessage())->send();
            } catch (Throwable $e) {
                Log::error('[Waitlist:Filament] ' . $operation . ' failed', ['entry_id' => $record->id, 'exception' => $e::class, 'message' => $e->getMessage()]);
                Notification::make()->danger()->title(__('waitlist.admin.failed'))->send();
            }
        };
    }
}
