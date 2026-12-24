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
}
