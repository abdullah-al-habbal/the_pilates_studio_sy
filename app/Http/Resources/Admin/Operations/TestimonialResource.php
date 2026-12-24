<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Operations;

use App\Models\Testimonial;
use App\Services\Testimonial\TestimonialFields;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Testimonial */
final class TestimonialResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $texts = fn (string $field): array => collect(TestimonialFields::LOCALES)
            ->mapWithKeys(fn (string $locale): array => [$locale => (string) $this->resource->getTranslation($field, $locale, false)])
            ->all();

        return [
            'id' => $this->id,
            'version' => TestimonialFields::version($this->resource),
            'name' => $texts('name'),
            'role' => $texts('role'),
            'quote' => $texts('quote'),
            'rating' => (int) $this->rating,
            'is_active' => (bool) $this->is_active,
            'photo_url' => $this->avatar_url,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
