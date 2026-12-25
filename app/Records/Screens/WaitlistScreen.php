<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Exceptions\RecordRefusedException;
use App\Exceptions\WaitlistException;
use App\Models\ClassCategory;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Records\Action;
use App\Records\Screen;
use App\Services\Waitlist\WaitlistOfferService;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;

/** Who is waiting for a full class. Clients join from the app; staff can remove or give a free seat. */
final class WaitlistScreen extends Screen
{
    public function key(): string
    {
        return 'waitlist';
    }

    public function group(): string
    {
        return 'studio';
    }

    public function model(): string
    {
        return WaitlistEntry::class;
    }

    public function badge(): ?string
    {
        $live = WaitlistEntry::query()->live()->count();

        return $live === 0 ? null : (string) $live;
    }

    public function query(): Builder
    {
        return parent::query()->with(['user', 'classSession.class.category', 'pendingOffer']);
    }

    public function searchable(): array
    {
        return ['user.fullname', 'user.phone_number', 'classSession.class.title'];
    }

    public function sorts(): array
    {
        return [
            'joined' => [$this->text('sort_joined'), fn (Builder $query) => $query->latest('joined_at')->latest('id')],
            'first' => [$this->text('sort_first'), fn (Builder $query) => $query->oldest('joined_at')->oldest('id')],
            'resolved' => [$this->text('sort_resolved'), fn (Builder $query) => $query->orderByDesc('resolved_at')->orderByDesc('id')],
        ];
    }

    public function lookups(): array
    {
        return ['people' => $this->people()];
    }

    public function filters(): array
    {
        $yesNo = ['yes' => $this->common('yes'), 'no' => $this->common('no')];
        $urgent = fn (Builder $vacancy) => $vacancy->open()->where('mode', 'urgent');

        return [
            'live' => [
                'label' => $this->text('list'),
                'options' => ['live' => $this->text('live'), 'history' => $this->text('closed')],
                'apply' => fn (Builder $query, string $value) => $value === 'live' ? $query->live() : $query->closed(),
            ],
            'person' => $this->personFilter(fn (Builder $query, string $value) => $query->where('user_id', $value)),
            'status' => [
                'label' => $this->text('status'),
                'options' => collect(WaitlistEntryStatusEnum::cases())->mapWithKeys(fn (WaitlistEntryStatusEnum $state): array => [$state->value => $state->getLabel()])->all(),
                'apply' => fn (Builder $query, string $value) => $query->where('status', $value),
            ],
            'category' => [
                'label' => $this->text('category'),
                'options' => ClassCategory::query()->get()->mapWithKeys(fn (ClassCategory $category): array => [$category->id => $this->translated($category, 'name')])->all(),
                'apply' => fn (Builder $query, string $value) => $query->whereHas('classSession.class', fn (Builder $class) => $class->where('class_category_id', $value)),
            ],
            'staff' => [
                'label' => $this->text('added_by_staff'),
                'options' => $yesNo,
                'apply' => fn (Builder $query, string $value) => $value === 'yes' ? $query->whereNotNull('added_by_admin_id') : $query->whereNull('added_by_admin_id'),
            ],
            'offer' => [
                'label' => $this->text('has_offer'),
                'options' => $yesNo,
                'apply' => fn (Builder $query, string $value) => $value === 'yes' ? $query->whereHas('pendingOffer') : $query->whereDoesntHave('pendingOffer'),
            ],
            'urgent' => [
                'label' => $this->text('urgent'),
                'options' => $yesNo,
                'apply' => fn (Builder $query, string $value) => $value === 'yes'
                    ? $query->whereHas('classSession.waitlistVacancies', $urgent)
                    : $query->whereDoesntHave('classSession.waitlistVacancies', $urgent),
            ],
            'from' => $this->dateFilter($this->text('from'), fn (Builder $query, string $value) => $query->whereHas('classSession', fn (Builder $session) => $session->whereDate('date', '>=', $value))),
            'until' => $this->dateFilter($this->text('until'), fn (Builder $query, string $value) => $query->whereHas('classSession', fn (Builder $session) => $session->whereDate('date', '<=', $value))),
        ];
    }

    private function tone(WaitlistEntryStatusEnum $state): string
    {
        return match (true) {
            $state === WaitlistEntryStatusEnum::OFFERED => 'warning',
            $state->isLive() => 'info',
            in_array($state, [WaitlistEntryStatusEnum::BOOKED, WaitlistEntryStatusEnum::BOOKED_BY_ADMIN, WaitlistEntryStatusEnum::BOOKED_DIRECTLY], true) => 'success',
            default => 'muted',
        };
    }

    public function card(Model $record): array
    {
        return [
            'title' => $record->user?->fullname ?? "#{$record->id}",
            'subtitle' => BookingSessionsScreen::sessionLabel($record->classSession),
            'badges' => [[$record->status->getLabel(), $this->tone($record->status)]],
            'lines' => [
                [$this->text('phone'), (string) $record->user?->phone_number],
                [$this->text('joined'), $this->date($record->joined_at, true)],
                ...($record->pendingOffer ? [[$this->text('offer_expires'), $this->date($record->pendingOffer->expires_at, true)]] : []),
            ],
        ];
    }

    public function actions(Model $record): array
    {
        if (! $record->isLive()) {
            return [];
        }

        $actions = [];

        if ($record->classSession !== null && $record->classSession->available_spots > 0) {
            $actions[] = Action::make('assign', $this->text('assign'), 'primary')->confirm(__('waitlist.admin.assign_confirm'));
        }

        $actions[] = Action::make('remove', $this->text('remove'), 'danger')->confirm(__('waitlist.admin.remove_confirm'));

        return $actions;
    }

    public function run(Model $record, string $action, array $data, User $actor): string
    {
        try {
            if ($action === 'assign') {
                app(WaitlistOfferService::class)->assignByAdmin((int) $record->class_session_id, (int) $record->id, $actor);

                return __('waitlist.admin.assigned');
            }

            app(WaitlistService::class)->removeByAdmin((int) $record->class_session_id, (int) $record->id, $actor);

            return $this->text('removed');
        } catch (WaitlistException $e) {
            $key = 'waitlist.admin.errors.' . $e->errorCode->value;

            throw new RecordRefusedException(! $e->hasCustomMessage && Lang::has($key) ? __($key) : $e->getMessage());
        }
    }

    public function detail(Model $record): array
    {
        return ['sections' => [['title' => $this->text('details'), 'items' => [
            [$this->text('person'), $record->user?->fullname],
            [$this->text('phone'), $record->user?->phone_number],
            [$this->text('class'), (string) $record->classSession?->class?->getTranslation('title', app()->getLocale())],
            [$this->text('date'), BookingSessionsScreen::sessionLabel($record->classSession)],
            [$this->text('status'), $record->status->getLabel()],
            [$this->text('position'), (string) (app(WaitlistService::class)->positionOf($record) ?? '—')],
            [$this->text('joined'), $this->date($record->joined_at, true)],
            [$this->text('offer_expires'), $this->date($record->pendingOffer?->expires_at, true)],
            [$this->text('added_by_staff'), $record->addedByAdmin?->fullname],
            [$this->text('resolved'), $this->date($record->resolved_at, true)],
        ]]]];
    }
}
