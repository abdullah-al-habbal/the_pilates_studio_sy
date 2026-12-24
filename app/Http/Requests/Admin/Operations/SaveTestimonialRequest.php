<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\SaveTestimonialCommand;
use App\Services\Testimonial\TestimonialFields as Fields;
use App\Support\Uploads\UploadLimit;
use Illuminate\Support\Facades\Auth;

/** Add and edit. Multipart POST, because PHP does not read files from a PUT body. */
final class SaveTestimonialRequest extends TestimonialRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'array:en,ar'],
            'name.en' => ['required', 'string', 'max:' . Fields::NAME_MAX],
            'name.ar' => ['required', 'string', 'max:' . Fields::NAME_MAX],
            'role' => ['sometimes', 'array:en,ar'],
            'role.*' => ['nullable', 'string', 'max:' . Fields::ROLE_MAX],
            'quote' => ['required', 'array:en,ar'],
            'quote.en' => ['required', 'string', 'max:' . Fields::QUOTE_MAX],
            'quote.ar' => ['required', 'string', 'max:' . Fields::QUOTE_MAX],
            'rating' => ['required', 'integer', 'between:1,5'],
            'is_active' => ['required', 'boolean'],
            'photo' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . UploadLimit::IMAGE_KILOBYTES],
            'remove_photo' => ['sometimes', 'boolean'],
            'version' => [$this->route('testimonialId') === null ? 'prohibited' : 'required', 'string'],
        ];
    }

    /** Plain sentences without a field name: each message is shown right under its field. */
    public function messages(): array
    {
        $text = fn (string $key, array $replace = []): string => __("dashboard.operations_ui.testimonials.errors.{$key}", $replace);
        $size = $text('image_size', ['size' => UploadLimit::imageMegabytes()]);

        return [
            'name.*.required' => $text('required'),
            'quote.*.required' => $text('required'),
            'name.required' => $text('required'),
            'quote.required' => $text('required'),
            'name.*.max' => $text('too_long'),
            'role.*.max' => $text('too_long'),
            'quote.*.max' => $text('too_long'),
            'rating.*' => $text('rating'),
            'photo.image' => $text('image_type'),
            'photo.mimes' => $text('image_type'),
            'photo.max' => $size,
            'photo.uploaded' => $size,
        ];
    }

    public function toCommand(): SaveTestimonialCommand
    {
        $data = $this->validated();
        $id = $this->route('testimonialId');

        return new SaveTestimonialCommand(
            testimonialId: $id === null ? null : (int) $id,
            actorId: (int) Auth::id(),
            name: $data['name'],
            role: $data['role'] ?? [],
            quote: $data['quote'],
            rating: (int) $data['rating'],
            isActive: (bool) $data['is_active'],
            photo: $data['photo'] ?? null,
            removePhoto: (bool) ($data['remove_photo'] ?? false),
            version: $data['version'] ?? null,
        );
    }
}
