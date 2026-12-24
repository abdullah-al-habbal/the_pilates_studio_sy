<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Models\NotificationTemplate;
use App\Models\User;
use App\Records\Field;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

final class NotificationTemplatesScreen extends Screen
{
    public function key(): string
    {
        return 'notification-templates';
    }

    public function group(): string
    {
        return 'system';
    }

    public function model(): string
    {
        return NotificationTemplate::class;
    }

    public function searchable(): array
    {
        return ['key', 'title'];
    }

    public function filters(): array
    {
        return ['active' => [
            'label' => $this->text('status'),
            'options' => ['yes' => $this->text('on'), 'no' => $this->text('off')],
            'apply' => fn (Builder $query, string $value) => $query->where('is_active', $value === 'yes'),
        ]];
    }

    public function sorts(): array
    {
        return parent::sorts() + ['key' => [$this->text('sort_key'), fn (Builder $query) => $query->orderBy('key')]];
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'title'),
            'subtitle' => $record->key,
            'badges' => [[$this->text($record->is_active ? 'on' : 'off'), $record->is_active ? 'success' : 'muted']],
            'lines' => [[$this->common('created_at'), $this->date($record->created_at)]],
        ];
    }

    public function fields(?Model $record): array
    {
        return [
            Field::make('text', 'key', $this->text('key'))->required()->max(100)->hint($this->text('key_hint'))
                ->rules([Rule::unique('notification_templates', 'key')->ignore($record?->getKey())]),
            Field::make('text', 'title', $this->text('title_field'))->localized()->required()->max(255),
            Field::make('textarea', 'body', $this->text('body'))->localized()->required()->max(2000)->hint($this->text('body_hint')),
            Field::make('toggle', 'is_active', $this->text('enabled'))->default(true),
            Field::make('repeater', 'data', $this->text('data'))->fields([
                Field::make('text', 'name', $this->text('data_name'))->required()->max(100),
                Field::make('text', 'value', $this->text('data_value'))->max(500),
            ]),
        ];
    }

    public function values(Model $record): array
    {
        return ['data' => collect($record->data ?? [])
            ->map(fn (mixed $value, string|int $name): array => ['name' => (string) $name, 'value' => is_scalar($value) ? (string) $value : json_encode($value)])
            ->values()->all()] + parent::values($record);
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        if (array_key_exists('data', $data)) {
            $data['data'] = collect($data['data'])->pluck('value', 'name')->all() ?: null;
        }

        return parent::save($record, $data, $actor);
    }

    public function canDelete(Model $record): bool|string
    {
        return true;
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('key'), $record->key],
                [$this->text('enabled'), $this->common($record->is_active ? 'yes' : 'no')],
                [$this->text('title_field') . ' (EN)', $record->getTranslation('title', 'en', false)],
                [$this->text('title_field') . ' (AR)', $record->getTranslation('title', 'ar', false)],
                [$this->text('body') . ' (EN)', $record->getTranslation('body', 'en', false)],
                [$this->text('body') . ' (AR)', $record->getTranslation('body', 'ar', false)],
            ]],
            $this->timestamps($record),
        ]];
    }
}
