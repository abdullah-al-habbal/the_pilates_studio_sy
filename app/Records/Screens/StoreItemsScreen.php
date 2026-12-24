<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Models\CenterMerchandise;
use App\Models\CenterMerchandiseCategory;
use App\Models\CenterMerchandiseImage;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\User;
use App\Records\Field;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** What the studio sells: stock, prices and photos. Selling happens on the Store tab and in Store orders. */
final class StoreItemsScreen extends Screen
{
    public function key(): string
    {
        return 'store-items';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function model(): string
    {
        return CenterMerchandise::class;
    }

    public function query(): Builder
    {
        return parent::query()->with(['category', 'prices', 'images']);
    }

    public function searchable(): array
    {
        return ['name', 'category.name'];
    }

    private function categories(): array
    {
        return CenterMerchandiseCategory::query()->get()->mapWithKeys(fn (CenterMerchandiseCategory $category): array => [$category->id => $this->translated($category, 'name')])->all();
    }

    public function filters(): array
    {
        return [
            'deleted' => $this->deletedFilter(),
            'category' => [
                'label' => $this->text('category'),
                'options' => $this->categories(),
                'apply' => fn (Builder $query, string $value) => $query->where('category_id', $value),
            ],
        ];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'name' => [$this->text('sort_name'), fn (Builder $query) => $query->orderBy('name->' . app()->getLocale())->orderBy('id')],
            'stock' => [$this->text('sort_stock'), fn (Builder $query) => $query->orderBy('stock_quantity')->orderBy('id')],
            'category' => [$this->text('sort_category'), fn (Builder $query) => $query->orderBy(CenterMerchandiseCategory::query()->select('name->' . app()->getLocale())->whereColumn('center_merchandise_categories.id', 'center_merchandises.category_id')->limit(1))->orderBy('id')],
        ];
    }

    private function price(Model $record): string
    {
        $base = $record->getBasePrice();

        return $base === null ? '—' : number_format($base) . ' ' . strtoupper((string) config('currency.base_currency'));
    }

    private function photo(?CenterMerchandiseImage $image): ?string
    {
        return $image?->url ? Storage::disk('public')->url($image->url) : null;
    }

    public function card(Model $record): array
    {
        $stock = (int) $record->stock_quantity;

        return [
            'title' => $this->translated($record, 'name'),
            'subtitle' => $this->translated($record->category, 'name'),
            'image' => $this->photo($record->images->firstWhere('is_primary', true) ?? $record->images->first()),
            'badges' => [[$this->text('stock_count', ['count' => $stock]), $stock === 0 ? 'danger' : ($stock < 5 ? 'warning' : 'success')]],
            'lines' => [[$this->text('price'), $this->price($record)]],
        ];
    }

    public function canCreate(): bool
    {
        return true;
    }

    public function fields(?Model $record): array
    {
        $stock = (int) ($record?->stock_quantity ?? 0);

        return [
            Field::make('text', 'name', $this->text('name'))->localized()->required()->max(255),
            Field::make('textarea', 'description', $this->text('description_field'))->localized()->max(5000),
            Field::make('select', 'category_id', $this->text('category'))->required()->options($this->categories()),
            Field::make('number', 'stock_quantity', $this->text('stock'))->required()->default(0)->rules(['integer', 'min:' . $stock, 'max:1000000'])
                ->hint($stock > 0 ? $this->text('stock_hint', ['min' => $stock]) : null),
            Field::make('repeater', 'prices', $this->text('prices'))->hint($this->text('prices_hint'))->fields([
                Field::make('select', 'currency_id', $this->text('currency'))->required()->rules(['distinct'])
                    ->options(Currency::query()->orderBy('code')->get()->mapWithKeys(fn (Currency $currency): array => [$currency->id => $currency->code])),
                Field::make('number', 'amount', $this->text('amount'))->required()->rules(['integer', 'min:0']),
            ]),
            Field::make('gallery', 'photos', $this->text('photos')),
        ];
    }

    public function values(Model $record): array
    {
        return [
            'name' => $this->value($record, Field::make('text', 'name', '')->localized()),
            'description' => $this->value($record, Field::make('text', 'description', '')->localized()),
            'category_id' => $record->category_id,
            'stock_quantity' => $record->stock_quantity,
            'prices' => $record->prices->map(fn (Model $price): array => ['currency_id' => (string) $price->currency_id, 'amount' => (string) $price->amount])->all(),
            'photos' => $record->images->map(fn (CenterMerchandiseImage $image): array => ['id' => $image->id, 'url' => $this->photo($image), 'primary' => (bool) $image->is_primary])->values()->all(),
        ];
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        $record ??= new CenterMerchandise;
        $this->fill($record, array_filter($this->fields($record->exists ? $record : null), fn (Field $field): bool => ! in_array($field->name, ['prices', 'photos'], true)), $data);
        $record->save();

        $prices = $data['prices'] ?? [];
        $record->prices()->whereNotIn('currency_id', array_column($prices, 'currency_id'))->delete();

        foreach ($prices as $price) {
            $row = $record->prices()->firstOrNew(['currency_id' => (int) $price['currency_id']]);
            $row->forceFill(['currency_id' => (int) $price['currency_id'], 'amount' => (int) $price['amount']])->save();
        }

        $removed = $record->images()->whereKey($data['photos_remove'] ?? [])->get();
        $removed->each->delete();
        Storage::disk('public')->delete($removed->pluck('url')->filter()->all());

        foreach ($data['photos'] ?? [] as $photo) {
            if ($photo instanceof UploadedFile) {
                $record->images()->create(['url' => $photo->store('merchandise-images', 'public'), 'is_primary' => false]);
            }
        }

        // Exactly one main photo: the chosen one, else the one already chosen, else the first.
        $images = $record->images()->orderBy('id')->get();
        $main = $images->firstWhere('id', (int) ($data['photos_primary'] ?? 0)) ?? $images->firstWhere('is_primary', true) ?? $images->first();

        foreach ($images as $image) {
            $image->forceFill(['is_primary' => $image->is($main)])->save();
        }

        return $record->unsetRelation('prices')->unsetRelation('images');
    }

    public function canDelete(Model $record): bool|string
    {
        return true;
    }

    public function canForceDelete(Model $record): bool|string
    {
        return MerchandiseOrder::query()->where('merchandise_id', $record->getKey())->exists() ? $this->text('force_blocked') : true;
    }

    public function forceDelete(Model $record, User $actor): void
    {
        $paths = $record->images->pluck('url')->filter()->all();
        $record->images()->delete();
        $record->prices()->delete();
        $record->forceDelete();
        Storage::disk('public')->delete($paths);
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('name'), $this->translated($record, 'name')],
                [$this->text('category'), $this->translated($record->category, 'name')],
                [$this->text('description_field'), $this->translated($record, 'description')],
                [$this->text('price'), $this->price($record)],
                [$this->text('stock'), (string) $record->stock_quantity],
                [$this->text('photos'), $record->images->map(fn (CenterMerchandiseImage $image): ?string => $this->photo($image))->filter()->values()->all(), 'images'],
            ]],
            $this->timestamps($record),
        ]];
    }
}
