<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\Testimonial;
use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;

final readonly class ShowTestimonialHandler
{
    public function __construct(private TestimonialEloquentRepository $testimonials) {}

    public function handle(int $testimonialId): Testimonial
    {
        return $this->testimonials->findOrFail($testimonialId);
    }
}
