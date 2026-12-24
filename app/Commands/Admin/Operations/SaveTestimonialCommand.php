<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations;

use Illuminate\Http\UploadedFile;

/** One form, used to add ($testimonialId null) and to edit. */
final readonly class SaveTestimonialCommand
{
    /**
     * @param  array{en: string, ar: string}  $name
     * @param  array{en?: string|null, ar?: string|null}  $role
     * @param  array{en: string, ar: string}  $quote
     * @param  string|null  $version  what the admin had on screen when editing
     */
    public function __construct(
        public ?int $testimonialId,
        public int $actorId,
        public array $name,
        public array $role,
        public array $quote,
        public int $rating,
        public bool $isActive,
        public ?UploadedFile $photo = null,
        public bool $removePhoto = false,
        public ?string $version = null,
    ) {}
}
