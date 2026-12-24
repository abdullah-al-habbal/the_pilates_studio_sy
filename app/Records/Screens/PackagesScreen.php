<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Enums\BookingStatusEnum;
use App\Enums\PackageTypeEnum;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\Package;
use App\Models\User;
use App\Records\Field;
use App\Records\Screen;
use App\Services\Currency\CurrencyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What clients buy: a number of sessions, for a time, at a price. */
final class PackagesScreen extends Screen
{
    public function key(): string
    {
        return 'packages';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function model(): string
    {
        return Package::class;
    }

    public function query(): Builder
    {
        return parent::query()->with('prices')
            ->withCount('bookings')
            ->withCount(['bookings as active_bookings_count' => fn (Builder $query) => $query->where('status', BookingStatusEnum::ACTIVE)]);
    }

    public function searchable(): array
    {
        return ['name'];
    }

    public function filters(): array
    {
        return [
            'deleted' => $this->deletedFilter(),
            'active' => [
                'label' => $this->text('status'),
                'options' => ['yes' => $this->text('on'), 'no' => $this->text('off')],
                'apply' => fn (Builder $query, string $value) => $query->where('is_active', $value === 'yes'),
            ],
        ];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'credits' => [$this->text('sort_credits'), fn (Builder $query) => $query->orderByDesc('total_credits')->orderBy('id')],
            'bookings' => [$this->text('sort_bookings'), fn (Builder $query) => $query->orderByDesc('bookings_count')->orderBy('id')],
            'active' => [$this->text('sort_active'), fn (Builder $query) => $query->orderByDesc('active_bookings_count')->orderBy('id')],
            'type' => [$this->text('sort_type'), fn (Builder $query) => $query->orderBy('type')->orderBy('id')],
        ];
    }

    private function type(?PackageTypeEnum $type): string
    {
        return $type === null ? '—' : $this->text("types.{$type->value}");
    }

    private function price(Model $record): string
    {
        $base = $record->getBasePrice();

        return $base === null ? '—' : number_format($base) . ' ' . app(CurrencyService::class)->getBaseCurrency()->code;
    }

    private function validity(Model $record): string
    {
        return $record->validity_days ? $this->text('days', ['count' => $record->validity_days]) : $this->text('unlimited');
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'name'),
            'badges' => [
                [$this->text($record->is_active ? 'on' : 'off'), $record->is_active ? 'success' : 'muted'],
                [$this->type($record->type), 'info'],
            ],
            'lines' => [
                [$this->text('price'), $this->price($record)],
                [$this->text('credits'), (string) $record->total_credits],
                [$this->text('validity'), $this->validity($record)],
                [$this->text('bookings'), $this->text('counts', ['total' => (int) $record->bookings_count, 'active' => (int) $record->active_bookings_count])],
            ],
        ];
    }

    public function fields(?Model $record): array
    {
        $currencies = Currency::query()->orderBy('code')->get()->mapWithKeys(fn (Currency $currency): array => [$currency->id => $currency->code]);

        return [
            Field::make('text', 'name', $this->text('name'))->localized()->required()->max(255),
            Field::make('number', 'total_credits', $this->text('credits'))->required()->rules(['integer', 'min:1', 'max:100000']),
            Field::make('number', 'validity_days', $this->text('validity'))->rules(['integer', 'min:0', 'max:36500'])->default(0)->hint($this->text('validity_hint')),
            Field::make('select', 'type', $this->text('type'))->required()->default(PackageTypeEnum::STANDARD->value)
                ->options(collect(PackageTypeEnum::cases())->mapWithKeys(fn (PackageTypeEnum $type): array => [$type->value => $this->type($type)])),
            Field::make('toggle', 'is_active', $this->text('enabled'))->default(true),
            Field::make('repeater', 'prices', $this->text('prices'))->hint($this->text('prices_hint'))->fields([
                Field::make('select', 'currency_id', $this->text('currency'))->required()->options($currencies)->rules(['distinct']),
                Field::make('number', 'amount', $this->text('amount'))->required()->rules(['integer', 'min:0']),
            ]),
            Field::make('repeater', 'features', $this->text('features'))->fields([
                Field::make('text', 'value', $this->text('feature'))->required()->max(500),
                Field::make('text', 'name', $this->text('feature_name'))->max(100),
            ]),
        ];
    }

    public function values(Model $record): array
    {
        $features = $record->features ?? [];
        $list = array_is_list($features);

        return [
            'prices' => $record->prices->map(fn (Model $price): array => ['currency_id' => (string) $price->currency_id, 'amount' => (string) $price->amount])->all(),
            'features' => collect($features)->map(fn (mixed $value, string|int $name): array => [
                'name' => $list ? '' : (string) $name,
                'value' => is_scalar($value) ? (string) $value : (string) json_encode($value),
            ])->values()->all(),
            'validity_days' => $record->validity_days,
        ] + $this->plainValues($record);
    }

    /** The fields that are columns of the package itself. @return array<string, mixed> */
    private function plainValues(Model $record): array
    {
        $values = [];

        foreach ($this->fields($record) as $field) {
            if (! in_array($field->type, ['repeater'], true)) {
                $values[$field->name] = $this->value($record, $field);
            }
        }

        return $values;
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        $prices = $data['prices'] ?? [];
        $features = collect($data['features'] ?? []);
        unset($data['prices']);

        $data['validity_days'] = (int) ($data['validity_days'] ?? 0);
        $data['features'] = $features->isEmpty() ? null : ($features->every(fn (array $row): bool => blank($row['name'] ?? null))
            ? $features->pluck('value')->all()
            : $features->mapWithKeys(fn (array $row, int $index): array => [filled($row['name'] ?? null) ? $row['name'] : $index => $row['value']])->all());

        $record ??= new Package;
        $this->fill($record, array_filter($this->fields($record->exists ? $record : null), fn (Field $field): bool => $field->name !== 'prices'), $data);
        $record->save();

        $record->prices()->whereNotIn('currency_id', array_column($prices, 'currency_id'))->delete();

        foreach ($prices as $price) {
            $row = $record->prices()->firstOrNew(['currency_id' => (int) $price['currency_id']]);
            $row->forceFill(['currency_id' => (int) $price['currency_id'], 'amount' => (int) $price['amount']])->save();
        }

        return $record->unsetRelation('prices');
    }

    public function canDelete(Model $record): bool|string
    {
        return $record->bookings()->exists() ? $this->text('delete_blocked') : true;
    }

    public function canForceDelete(Model $record): bool|string
    {
        return Booking::query()->withoutGlobalScopes()->where('package_id', $record->getKey())->exists() ? $this->text('force_blocked') : true;
    }

    public function forceDelete(Model $record, User $actor): void
    {
        $record->prices()->delete();
        $record->forceDelete();
    }

    public function detail(Model $record): array
    {
        $bookings = $record->bookings()->with('user')->latest()->limit(50)->get();
        $features = collect($record->features ?? [])
            ->map(fn (mixed $value, string|int $name): string => (is_string($name) ? "{$name}: " : '') . (is_scalar($value) ? $value : json_encode($value)))
            ->implode("\n");

        return [
            'sections' => [
                ['title' => $this->text('details'), 'items' => [
                    [$this->text('name'), $this->translated($record, 'name')],
                    [$this->text('type'), $this->type($record->type)],
                    [$this->text('enabled'), $this->common($record->is_active ? 'yes' : 'no')],
                    [$this->text('credits'), (string) $record->total_credits],
                    [$this->text('validity'), $this->validity($record)],
                    [$this->text('price'), $this->price($record)],
                    [$this->text('features'), $features],
                ]],
                $this->timestamps($record),
            ],
            'tables' => [[
                'title' => $this->text('bookings'),
                'columns' => [$this->text('person'), $this->text('remaining'), $this->text('status'), $this->text('expires')],
                'rows' => $bookings->map(fn (Booking $booking): array => [
                    'cells' => [$booking->user?->fullname ?? "#{$booking->id}", "{$booking->remaining_credits} / {$booking->total_credits}", (string) $booking->status->getLabel(), $this->date($booking->expires_at)],
                    'url' => "/admin/operations#bookings/{$booking->id}",
                ])->all(),
                'more' => max(0, $record->bookings()->count() - $bookings->count()),
            ]],
        ];
    }
}
