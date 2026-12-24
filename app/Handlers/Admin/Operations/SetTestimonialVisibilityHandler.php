<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\Testimonial;
use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use Illuminate\Support\Facades\DB;

/** Show or hide only: the words and the photo are not touched, so an incomplete old record can still be hidden. */
final readonly class SetTestimonialVisibilityHandler
{
    public function __construct(private TestimonialEloquentRepository $testimonials) {}

    public function handle(int $testimonialId, bool $visible): Testimonial
    {
        return DB::transaction(function () use ($testimonialId, $visible): Testimonial {
            $testimonial = $this->testimonials->findForUpdateOrFail($testimonialId);
            $testimonial->is_active = $visible;
            $this->testimonials->save($testimonial);

            return $testimonial;
        });
    }
}
