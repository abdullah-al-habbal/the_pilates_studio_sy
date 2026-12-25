<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Enums\UserRoleEnum;
use App\Models\AppNotification;
use App\Models\User;
use App\Records\Field;
use App\Records\Lookup;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** What was sent to clients' app. New ones are sent from the Push notifications tab. */
final class AppNotificationsScreen extends Screen
{
    private const TYPES = ['text', 'image', 'alert', 'promo'];

    public function key(): string
    {
        return 'sent-notifications';
    }

    public function group(): string
    {
        return 'people';
    }

    public function model(): string
    {
        return AppNotification::class;
    }

    public function query(): Builder
    {
        return parent::query()->with('user');
    }

    public function searchable(): array
    {
        return ['title', 'type', 'user.fullname'];
    }

    public function lookups(): array
    {
        return ['people' => $this->people(), 'clients' => new Lookup(
            fn (): Builder => User::query()->where('role', UserRoleEnum::CUSTOMER)->orderBy('fullname'),
            ['fullname', 'phone_number'],
            fn (User $user): string => $user->fullname,
        )];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'name' => [$this->text('sort_title'), fn (Builder $query) => $query->orderBy('title->' . app()->getLocale())],
            'person' => [$this->text('sort_person'), fn (Builder $query) => $query->orderBy(User::query()->select('fullname')->whereColumn('users.id', 'app_notifications.user_id'))],
        ];
    }

    public function filters(): array
    {
        return ['person' => $this->personFilter(fn (Builder $query, string $value) => $query->where('user_id', $value)), 'read' => [
            'label' => $this->text('status'),
            'options' => ['yes' => $this->text('read'), 'no' => $this->text('unread')],
            'apply' => fn (Builder $query, string $value) => $value === 'yes' ? $query->whereNotNull('read_at') : $query->whereNull('read_at'),
        ]];
    }

    private function type(string $type): string
    {
        return in_array($type, self::TYPES, true) ? $this->text("types.{$type}") : $type;
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'title') ?: "#{$record->id}",
            'subtitle' => $record->user?->fullname,
            'image' => $record->type === 'image' ? $this->imageUrl($record) : null,
            'badges' => [
                [$this->type($record->type), 'info'],
                [$this->text($record->read_at ? 'read' : 'unread'), $record->read_at ? 'success' : 'warning'],
            ],
            'lines' => [[$this->text('sent'), $this->date($record->created_at, true)]],
        ];
    }

    private function imageUrl(Model $record): ?string
    {
        return $record->image ? Storage::disk('public')->url($record->image) : null;
    }

    public function canCreate(): bool
    {
        return false;
    }

    public function fields(?Model $record): array
    {
        if ($record === null) {
            return [];
        }

        $types = array_combine(self::TYPES, array_map($this->type(...), self::TYPES)) + [$record->type => $this->type($record->type)];

        return [
            Field::make('lookup', 'user_id', $this->text('person'))->required()
                ->lookup('clients', $this->lookups()['clients'], $record->user_id === null ? null : ['value' => (string) $record->user_id, 'label' => (string) $record->user?->fullname]),
            Field::make('select', 'type', $this->text('type'))->required()->options($types),
            Field::make('text', 'title', $this->text('title_field'))->localized()->required()->max(255),
            Field::make('textarea', 'message', $this->text('message'))->localized()->required()->max(2000),
            Field::make('image', 'image', $this->text('photo'))->hint($this->text('photo_hint')),
        ];
    }

    public function canDelete(Model $record): bool|string
    {
        return true;
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('type'), $this->type($record->type)],
                [$this->text('status'), $this->text($record->read_at ? 'read' : 'unread')],
                [$this->text('title_field'), $this->translated($record, 'title')],
                [$this->text('message'), $this->translated($record, 'message')],
                ...($record->type === 'image' ? [[$this->text('photo'), $this->imageUrl($record), 'image']] : []),
            ]],
            ['title' => $this->text('recipient'), 'items' => [
                [$this->text('person'), (string) $record->user?->fullname],
                [$this->text('email'), (string) $record->user?->email],
                [$this->text('read_at'), $this->date($record->read_at, true)],
                [$this->text('sent'), $this->date($record->created_at, true)],
                [$this->common('updated_at'), $this->date($record->updated_at, true)],
            ]],
        ]];
    }
}
