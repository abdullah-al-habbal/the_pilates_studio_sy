<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Models\CenterMerchandiseCategory;
use App\Records\Field;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class MerchandiseCategoriesScreen extends Screen
{
    public function key(): string
    {
        return 'merchandise-categories';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function model(): string
    {
        return CenterMerchandiseCategory::class;
    }

    public function query(): Builder
    {
        $query = $this->model()::query()->withCount('merchandises');

        return $query;
    }

    public function softDeletes(): bool
    {
        return false;
    }

    public function searchable(): array
    {
        return ['name'];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'name' => [$this->text('sort_name'), fn (Builder $query) => $query->orderBy('name->' . app()->getLocale())],
            'items' => [$this->text('sort_items'), fn (Builder $query) => $query->orderByDesc('merchandises_count')->orderBy('id')],
        ];
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'name'),
            'lines' => [[$this->text('items'), (string) ($record->merchandises_count ?? $record->merchandises()->count())]],
        ];
    }

    public function fields(?Model $record): array
    {
        return [Field::make('text', 'name', $this->text('name'))->localized()->required()->max(255)];
    }

    public function canDelete(Model $record): bool|string
    {
        return $record->merchandises()->exists() ? $this->text('delete_blocked') : true;
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('name'), $this->translated($record, 'name')],
                [$this->text('items'), (string) $record->merchandises()->count()],
            ]],
            $this->timestamps($record),
        ]];
    }
}
