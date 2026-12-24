<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\Testimonial;
use RuntimeException;

/** Another admin changed the testimonial after this one opened it. */
final class TestimonialConflictException extends RuntimeException
{
    public const CODE = 'TESTIMONIAL_CONFLICT';

    public function __construct(public readonly Testimonial $current)
    {
        parent::__construct(__('dashboard.operations_ui.testimonials.errors.conflict'));
    }
}
