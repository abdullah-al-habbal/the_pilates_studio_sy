<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Models\RecurrencePattern;
use App\Records\Field;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

final class RecurrencePatternsScreen extends Screen
{
    public function key(): string
    {
        return 'recurrence-patterns';
    }

    public function group(): string
    {
        return 'system';
    }

    public function model(): string
    {
        return RecurrencePattern::class;
    }

    public function query(): Builder
    {
        return parent::query()->withCount('classes');
    }

    public function searchable(): array
    {
        return ['name', 'label'];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'interval' => [$this->text('sort_interval'), fn (Builder $query) => $query->orderBy('interval_days')],
            'classes' => [$this->text('sort_classes'), fn (Builder $query) => $query->orderByDesc('classes_count')->orderBy('id')],
            'updated' => [$this->text('sort_updated'), fn (Builder $query) => $query->latest('updated_at')],
        ];
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'label') ?: $record->name,
            'subtitle' => $record->name,
            'lines' => [
                [$this->text('interval'), (string) $record->interval_days],
                [$this->text('classes'), (string) ($record->classes_count ?? $record->classes()->count())],
            ],
        ];
    }

    public function fields(?Model $record): array
    {
        return [
            Field::make('text', 'name', $this->text('name'))->required()->max(50)->hint($this->text('name_hint'))
                ->rules([Rule::unique('recurrence_patterns', 'name')->ignore($record?->getKey())]),
            Field::make('text', 'label', $this->text('label'))->localized()->required()->max(50),
            Field::make('number', 'interval_days', $this->text('interval'))->required()->rules(['integer', 'min:1', 'max:3650'])->hint($this->text('interval_hint')),
        ];
    }

    public function canDelete(Model $record): bool|string
    {
        return $record->classes()->withTrashed()->exists() ? $this->text('delete_blocked') : true;
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('name'), $record->name],
                [$this->text('label'), $this->translated($record, 'label')],
                [$this->text('interval'), (string) $record->interval_days],
                [$this->text('classes'), (string) $record->classes()->count()],
            ]],
            $this->timestamps($record),
        ]];
    }
}
