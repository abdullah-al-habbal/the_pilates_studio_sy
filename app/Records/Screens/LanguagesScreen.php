<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Exceptions\RecordRefusedException;
use App\Models\Language;
use App\Models\User;
use App\Records\Field;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

final class LanguagesScreen extends Screen
{
    public function key(): string
    {
        return 'languages';
    }

    public function group(): string
    {
        return 'system';
    }

    public function model(): string
    {
        return Language::class;
    }

    public function searchable(): array
    {
        return ['code', 'name'];
    }

    public function sorts(): array
    {
        return [
            'code' => [$this->text('sort_code'), fn (Builder $query) => $query->orderBy('code')],
            'name' => [$this->text('sort_name'), fn (Builder $query) => $query->orderBy('name')],
        ] + parent::sorts() + ['updated' => [$this->text('sort_updated'), fn (Builder $query) => $query->latest('updated_at')]];
    }

    public function card(Model $record): array
    {
        return [
            'title' => $record->name,
            'subtitle' => $record->code,
            'badges' => [
                [$this->text($record->is_active ? 'on' : 'off'), $record->is_active ? 'success' : 'muted'],
                ...($record->is_default ? [[$this->text('default'), 'info']] : []),
            ],
            'lines' => [[$this->text('direction'), strtoupper($record->direction)]],
        ];
    }

    public function fields(?Model $record): array
    {
        return [
            Field::make('text', 'code', $this->text('code'))->required()->max(10)->hint($this->text('code_hint'))
                ->rules([Rule::unique('languages', 'code')->ignore($record?->getKey())]),
            Field::make('text', 'name', $this->text('name'))->required()->max(50),
            Field::make('select', 'direction', $this->text('direction'))->required()->default('ltr')
                ->options(['ltr' => $this->text('ltr'), 'rtl' => $this->text('rtl')]),
            Field::make('toggle', 'is_active', $this->text('enabled'))->default(true),
            Field::make('toggle', 'is_default', $this->text('default'))->default(false),
        ];
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        if ($record?->is_default && ! $data['is_default']) {
            throw new RecordRefusedException($this->text('keep_a_default'));
        }

        if ($data['is_default'] && ! $data['is_active']) {
            throw new RecordRefusedException($this->text('default_must_be_on'));
        }

        $saved = parent::save($record, $data, $actor);

        if ($saved->is_default) {
            Language::query()->whereKeyNot($saved->getKey())->where('is_default', true)->update(['is_default' => false]);
        }

        return $saved;
    }

    public function canDelete(Model $record): bool|string
    {
        return $record->is_default ? $this->text('delete_blocked') : true;
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('name'), $record->name],
                [$this->text('code'), $record->code],
                [$this->text('direction'), strtoupper($record->direction)],
                [$this->text('enabled'), $this->common($record->is_active ? 'yes' : 'no')],
                [$this->text('default'), $this->common($record->is_default ? 'yes' : 'no')],
            ]],
            $this->timestamps($record),
        ]];
    }
}
