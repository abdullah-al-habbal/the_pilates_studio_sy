<?php

declare(strict_types=1);

namespace App\Records;

use App\Exceptions\RecordRefusedException;
use App\Models\User;
use App\Support\Operations\DatabaseSearch;
use App\Support\Time\StudioTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * One kind of record in the Operation Panel: what the list shows, what the form asks, what can be done.
 * The shared Actions and `modules/records.js` do the rest. Business rules stay in the services a screen calls.
 */
abstract class Screen
{
    /** The address: /admin/operations#{key} */
    abstract public function key(): string;

    /** Sidebar heading this screen is listed under: content, studio, sales, people, system. */
    abstract public function group(): string;

    /** @return class-string<Model> */
    abstract public function model(): string;

    /** @return array{title: string, subtitle?: string|null, image?: string|null, badges?: list<array{0: string, 1: string}>, lines?: list<array{0: string, 1: string}>} */
    abstract public function card(Model $record): array;

    public function gate(): string
    {
        return 'records.manage';
    }

    /** Texts live under dashboard.operations_ui.records.screens.{key} */
    public function text(string $key, array $replace = []): string
    {
        return __("dashboard.operations_ui.records.screens.{$this->key()}.{$key}", $replace);
    }

    /** A text shared by every screen. */
    public function common(string $key, array $replace = []): string
    {
        return __("dashboard.operations_ui.records.{$key}", $replace);
    }

    public function query(): Builder
    {
        $query = $this->model()::query();

        return $this->softDeletes() ? $query->withTrashed() : $query;
    }

    public function softDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->model()), true);
    }

    /** @return list<string> columns, or relation.column, the search box looks in (see DatabaseSearch) */
    public function searchable(): array
    {
        return [];
    }

    public function search(Builder $query, string $term): void
    {
        DatabaseSearch::apply($query, $this->searchable(), $term);
    }

    /** Lists too long for a dropdown, by name. A field or a filter of type "lookup" says which one it uses. @return array<string, Lookup> */
    public function lookups(): array
    {
        return [];
    }

    /** @return array{label: string, type: 'lookup', lookup: string, options: array{}, apply: \Closure} */
    protected function lookupFilter(string $label, string $lookup, \Closure $apply): array
    {
        return ['label' => $label, 'type' => 'lookup', 'lookup' => $lookup, 'options' => [], 'apply' => $apply];
    }

    /** @return array<string, array{label: string, options: array<int|string, string>, apply: \Closure, default?: string}> */
    public function filters(): array
    {
        return [];
    }

    /** For the records of one person; the screen has the lookup 'people' for it. */
    protected function personFilter(\Closure $apply): array
    {
        return $this->lookupFilter($this->text('person'), 'people', $apply);
    }

    protected function people(): Lookup
    {
        return new Lookup(fn (): Builder => User::withTrashed()->orderBy('fullname'), ['fullname', 'phone_number'], fn (User $user): string => $user->fullname);
    }

    /** A small count shown beside the screen's name in the sidebar. */
    public function badge(): ?string
    {
        return null;
    }

    /** @return array{label: string, type: 'date', options: array{}, apply: \Closure} */
    protected function dateFilter(string $label, \Closure $apply): array
    {
        return ['label' => $label, 'type' => 'date', 'options' => [], 'apply' => $apply];
    }

    /** The first one is the default. @return array<string, array{0: string, 1: \Closure}> */
    public function sorts(): array
    {
        return [
            'newest' => [$this->common('sort_newest'), fn (Builder $query) => $query->latest()->latest('id')],
            'oldest' => [$this->common('sort_oldest'), fn (Builder $query) => $query->oldest()->oldest('id')],
        ];
    }

    /** Null record: the form that adds one. An empty list means there is no such form. @return list<Field> */
    public function fields(?Model $record): array
    {
        return [];
    }

    public function canCreate(): bool
    {
        return $this->fields(null) !== [];
    }

    public function canEdit(Model $record): bool
    {
        return ! $this->trashed($record) && $this->fields($record) !== [];
    }

    /** True, false (no delete at all) or the reason it is not possible now. */
    public function canDelete(Model $record): bool|string
    {
        return false;
    }

    public function canForceDelete(Model $record): bool|string
    {
        return $this->canDelete($record);
    }

    public function trashed(Model $record): bool
    {
        return $this->softDeletes() && $record->trashed();
    }

    /** @return array<string, mixed> what the form is filled with */
    public function values(Model $record): array
    {
        $values = [];

        foreach ($this->fields($record) as $field) {
            $values[$field->name] = $this->value($record, $field);
        }

        return $values;
    }

    protected function value(Model $record, Field $field): mixed
    {
        if ($field->localized) {
            return collect(Field::LOCALES)
                ->mapWithKeys(fn (string $locale): array => [$locale => (string) $record->getTranslation($field->name, $locale, false)])
                ->all();
        }

        $value = $record->getAttribute($field->name);

        return match (true) {
            $field->type === 'image' => $value ? Storage::disk('public')->url($value) : null,
            $field->type === 'password' => '',
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format($field->type === 'date' ? 'Y-m-d' : 'Y-m-d\TH:i'),
            $field->type === 'time' && is_string($value) => substr($value, 0, 5),
            $field->type === 'toggle' => (bool) $value,
            default => $value,
        };
    }

    /** Changes when someone else saved meanwhile. */
    public function version(Model $record): string
    {
        return hash('xxh128', (string) json_encode([$this->values($record), $record->getAttribute('updated_at')?->toIso8601String()]));
    }

    /**
     * Stores what the form sent. Override to go through a service.
     *
     * @param  array<string, mixed>  $data  validated
     */
    public function save(?Model $record, array $data, User $actor): Model
    {
        $record ??= new ($this->model());
        $replaced = $this->fill($record, $this->fields($record->exists ? $record : null), $data);
        $record->save();
        $this->discard($replaced);

        return $record;
    }

    /**
     * @param  list<Field>  $fields
     * @param  array<string, mixed>  $data
     *
     * @return list<string> photo paths that are no longer used
     */
    protected function fill(Model $record, array $fields, array $data): array
    {
        $replaced = [];

        foreach ($fields as $field) {
            if ($field->disabled) {
                continue;
            }

            $name = $field->name;

            if ($field->type === 'image') {
                $photo = $data[$name] ?? null;

                if ($photo instanceof UploadedFile) {
                    $replaced[] = $record->getAttribute($name);
                    $record->setAttribute($name, $photo->store($this->key() . '/' . now()->format('Y/m/d'), 'public'));
                } elseif ($data["remove_{$name}"] ?? false) {
                    $replaced[] = $record->getAttribute($name);
                    $record->setAttribute($name, null);
                }
            } elseif (! array_key_exists($name, $data)) {
                continue;
            } elseif ($field->localized) {
                foreach (Field::LOCALES as $locale) {
                    filled($data[$name][$locale] ?? null)
                        ? $record->setTranslation($name, $locale, $data[$name][$locale])
                        : $record->forgetTranslation($name, $locale);
                }
            } else {
                $record->setAttribute($name, $data[$name]);
            }
        }

        return array_values(array_filter($replaced));
    }

    /** @param list<string> $paths removed once nothing else points at them */
    protected function discard(array $paths): void
    {
        foreach ($paths as $path) {
            foreach ($this->fields(null) ?: [] as $field) {
                if ($field->type === 'image' && $this->model()::query()->where($field->name, $path)->exists()) {
                    continue 2;
                }
            }

            Storage::disk('public')->delete($path);
        }
    }

    /**
     * The first sections say what the record is. Those that are `folded`, and the related() lists, open when asked for.
     *
     * @return array{sections?: list<array{title: string, items: list<array{0: string, 1: mixed, 2?: string}>, folded?: bool}>, tables?: list<array{title: string, columns: list<string>, rows: list<array{cells: list<string>, url?: string|null}>, total: int, all: string|null}>}
     */
    public function detail(Model $record): array
    {
        return [];
    }

    /**
     * What belongs to a record: the newest few, how many there are, and the list with all of them.
     *
     * @param  list<string>  $columns
     * @param  Builder<Model>|Relation<Model, Model, mixed>  $query  in the order it is shown
     * @param  \Closure(Model): array{cells: list<string>, url?: string|null}  $row
     * @param  string|null  $all  its address in the panel; without one more of them are shown here
     */
    protected function related(string $title, array $columns, Builder|Relation $query, \Closure $row, ?string $all = null): array
    {
        $limit = $all === null ? 20 : 5;
        $total = (clone $query)->count();

        return [
            'title' => $title,
            'columns' => $columns,
            'total' => $total,
            'rows' => $total === 0 ? [] : $query->limit($limit)->get()->map($row)->values()->all(),
            'all' => $total > $limit ? $all : null,
        ];
    }

    /** @return list<Action> what else can be done with this one, delete and restore aside */
    public function actions(Model $record): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data  validated against the action's fields
     *
     * @return string what to tell staff
     */
    public function run(Model $record, string $action, array $data, User $actor): string
    {
        throw new RecordRefusedException($this->common('errors.not_allowed'));
    }

    /** The built-in delete, restore and permanent delete, in front of the screen's own actions. @return list<Action> */
    public function allActions(Model $record): array
    {
        $actions = $this->trashed($record) ? [] : $this->actions($record);

        if ($this->trashed($record)) {
            $actions[] = Action::make('restore', $this->common('restore'), 'primary')->confirm($this->common('restore_confirm'));

            if ($this->canForceDelete($record) === true) {
                $actions[] = Action::make('force_delete', $this->common('force_delete'), 'danger')->confirm($this->common('force_delete_confirm'));
            }
        } elseif ($this->canDelete($record) === true) {
            $actions[] = Action::make('delete', $this->common('delete'), 'danger')
                ->confirm($this->common($this->softDeletes() ? 'delete_soft_confirm' : 'delete_confirm'));
        }

        return $actions;
    }

    public function delete(Model $record, User $actor): void
    {
        $record->delete();
    }

    public function forceDelete(Model $record, User $actor): void
    {
        $paths = array_values(array_filter(array_map(
            fn (Field $field): ?string => $field->type === 'image' ? $record->getAttribute($field->name) : null,
            $this->fields(null),
        )));

        $this->softDeletes() ? $record->forceDelete() : $record->delete();
        $this->discard($paths);
    }

    public function restore(Model $record, User $actor): void
    {
        $record->restore();
    }

    /** @return list<Action> offered when rows are selected; each runs like the row action of the same key */
    public function bulkActions(): array
    {
        $actions = [];

        if ($this->hasDelete()) {
            $actions[] = Action::make('delete', $this->common('delete_selected'), 'danger')->confirm($this->common('bulk_delete_confirm'));
        }

        if ($this->softDeletes() && $this->hasDelete()) {
            $actions[] = Action::make('restore', $this->common('restore_selected'))->confirm($this->common('bulk_restore_confirm'));
            $actions[] = Action::make('force_delete', $this->common('force_delete_selected'), 'danger')->confirm($this->common('bulk_force_confirm'));
        }

        return $actions;
    }

    /** Whether this kind of record can be deleted at all; canDelete() answers for one. */
    protected function hasDelete(): bool
    {
        return (new \ReflectionMethod($this, 'canDelete'))->class !== self::class;
    }

    /** @return array{label: string, options: array<string, string>, apply: \Closure, default: string} */
    protected function deletedFilter(): array
    {
        return [
            'label' => $this->common('deleted_filter'),
            'options' => ['active' => $this->common('active'), 'deleted' => $this->common('deleted'), 'all' => $this->common('all')],
            'default' => 'active',
            'apply' => fn (Builder $query, string $value) => match ($value) {
                'active' => $query->whereNull($query->qualifyColumn('deleted_at')),
                'deleted' => $query->whereNotNull($query->qualifyColumn('deleted_at')),
                default => $query,
            },
        ];
    }

    /** Both languages of a translated attribute, the panel's first. */
    protected function translated(?Model $record, string $attribute): string
    {
        if ($record === null) {
            return '';
        }

        return (string) ($record->getTranslation($attribute, app()->getLocale(), false) ?: $record->getTranslation($attribute, 'en'));
    }

    /** On the studio clock. A plain date is stored at midnight, which is still the same day there. */
    protected function date(?\DateTimeInterface $date, bool $time = false): string
    {
        return $time ? StudioTime::dateTimeText($date) : StudioTime::dateText($date === null ? null : StudioTime::local($date));
    }

    /** @return array{title: string, items: list<array{0: string, 1: string}>, folded: true} */
    protected function timestamps(Model $record): array
    {
        $items = [
            [$this->common('created_at'), $this->date($record->created_at, true)],
            [$this->common('updated_at'), $this->date($record->updated_at, true)],
        ];

        if ($this->trashed($record)) {
            $items[] = [$this->common('deleted_at'), $this->date($record->deleted_at, true)];
        }

        return ['title' => $this->common('history'), 'items' => $items, 'folded' => true];
    }
}
