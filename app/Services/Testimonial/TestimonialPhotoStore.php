<?php

declare(strict_types=1);

namespace App\Services\Testimonial;

use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use App\Services\Log\LoggingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final readonly class TestimonialPhotoStore
{
    private const ROOT = 'testimonials/';

    public function __construct(
        private TestimonialEloquentRepository $testimonials,
        private LoggingService $logger,
    ) {}

    public function store(UploadedFile $photo): string
    {
        return $photo->store(self::ROOT . now()->format('Y/m/d'), 'public')
            ?: throw new RuntimeException('The testimonial photo could not be stored.');
    }

    /** Removes a file no testimonial points at any more. A failure is logged: the change is already saved. */
    public function discard(?string $path): void
    {
        try {
            if ($path !== null && str_starts_with($path, self::ROOT) && ! $this->testimonials->avatarIsUsed($path)) {
                Storage::disk('public')->delete($path);
            }
        } catch (\Throwable $e) {
            $this->logger->error('A replaced testimonial photo could not be removed', ['exception' => $e, 'path' => $path]);
        }
    }
}
