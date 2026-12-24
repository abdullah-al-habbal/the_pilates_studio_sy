<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Models\ClassCategory;
use App\Models\Classes;
use App\Records\Field;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

final class ClassCategoriesScreen extends Screen
{
    public function key(): string
    {
        return 'class-categories';
    }

    public function group(): string
    {
        return 'studio';
    }

    public function model(): string
    {
        return ClassCategory::class;
    }

    public function query(): Builder
    {
        return parent::query()->withCount('classes');
    }

    public function searchable(): array
    {
        return ['name', 'slug', 'color'];
    }

    public function filters(): array
    {
        return ['deleted' => $this->deletedFilter()];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'name' => [$this->text('sort_name'), fn (Builder $query) => $query->orderBy('name->' . app()->getLocale())],
            'classes' => [$this->text('sort_classes'), fn (Builder $query) => $query->orderByDesc('classes_count')->orderBy('id')],
            'updated' => [$this->text('sort_updated'), fn (Builder $query) => $query->latest('updated_at')],
        ];
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'name'),
            'subtitle' => $record->slug,
            'lines' => [
                [$this->text('classes'), (string) ($record->classes_count ?? $record->classes()->count())],
                [$this->text('color'), $record->color ?: '—'],
            ],
        ];
    }

    public function fields(?Model $record): array
    {
        return [
            Field::make('text', 'name', $this->text('name'))->localized()->required()->max(100),
            Field::make('text', 'slug', $this->text('slug'))->required()->max(100)->hint($this->text('slug_hint'))
                ->rules([Rule::unique('class_categories', 'slug')->ignore($record?->getKey())]),
            Field::make('text', 'color', $this->text('color'))->max(30)->hint($this->text('color_hint')),
        ];
    }

    public function canDelete(Model $record): bool|string
    {
        return $record->classes()->exists() ? $this->text('delete_blocked') : true;
    }

    public function canForceDelete(Model $record): bool|string
    {
        return $record->classes()->withTrashed()->exists() ? $this->text('force_blocked') : true;
    }

    public function detail(Model $record): array
    {
        $locale = app()->getLocale();
        $classes = $record->classes()->with('instructor')->orderBy('id')->limit(50)->get();

        return [
            'sections' => [
                ['title' => $this->text('details'), 'items' => [
                    [$this->text('name'), $this->translated($record, 'name')],
                    [$this->text('slug'), $record->slug],
                    [$this->text('color'), $record->color, preg_match('/^#[0-9a-f]{3,8}$/i', (string) $record->color) ? 'color' : 'text'],
                ]],
                $this->timestamps($record),
            ],
            'tables' => [[
                'title' => $this->text('classes'),
                'columns' => [$this->text('class'), $this->text('instructor')],
                'rows' => $classes->map(fn (Classes $class): array => [
                    'cells' => [$class->getTranslation('title', $locale), (string) $class->instructor?->getTranslation('name', $locale)],
                    'url' => route('admin.operations.classes.detail', $class->id, false),
                ])->all(),
                'more' => max(0, $record->classes()->count() - $classes->count()),
            ]],
        ];
    }
}
