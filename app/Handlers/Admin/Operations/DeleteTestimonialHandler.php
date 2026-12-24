<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use App\Services\Log\LoggingService;
use App\Services\Testimonial\TestimonialPhotoStore;
use Illuminate\Support\Facades\DB;

final readonly class DeleteTestimonialHandler
{
    public function __construct(
        private TestimonialEloquentRepository $testimonials,
        private TestimonialPhotoStore $photos,
        private LoggingService $logger,
    ) {}

    public function handle(int $testimonialId, int $actorId): void
    {
        $path = DB::transaction(function () use ($testimonialId): ?string {
            $testimonial = $this->testimonials->findForUpdateOrFail($testimonialId);
            $this->testimonials->delete($testimonial);

            return $testimonial->avatar;
        });

        $this->photos->discard($path);
        $this->logger->warning('Testimonial deleted', ['testimonial_id' => $testimonialId, 'actor_id' => $actorId]);
    }

    /**
     * All or nothing. One that another admin already deleted is skipped.
     *
     * @param  list<int>  $testimonialIds
     *
     * @return int how many were deleted
     */
    public function handleMany(array $testimonialIds, int $actorId): int
    {
        $paths = DB::transaction(function () use ($testimonialIds): array {
            $paths = [];

            foreach ($this->testimonials->allOrderedForUpdate()->whereIn('id', $testimonialIds) as $testimonial) {
                $this->testimonials->delete($testimonial);
                $paths[$testimonial->id] = $testimonial->avatar;
            }

            return $paths;
        });

        foreach ($paths as $testimonialId => $path) {
            $this->photos->discard($path);
            $this->logger->warning('Testimonial deleted', ['testimonial_id' => $testimonialId, 'actor_id' => $actorId]);
        }

        return count($paths);
    }
}
