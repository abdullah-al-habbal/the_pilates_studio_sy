<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations;

use App\Models\CenterMerchandise;
use App\Support\Operations\ListedPrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read CenterMerchandise $resource
 */
class MerchandiseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->getTranslation('name', app()->getLocale()),
            'base_price' => ListedPrice::of($this->resource),
            'stock_quantity' => $this->resource->stock_quantity,
            'category' => $this->resource->category?->name,
        ];
    }
}
