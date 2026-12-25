<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\ListTestimonialsCommand;
use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListTestimonialsHandler
{
    public function __construct(private TestimonialEloquentRepository $testimonials) {}

    /** @return array{page: LengthAwarePaginator, firstId: int|null, lastId: int|null, total: int, shown: int} */
    public function handle(ListTestimonialsCommand $command): array
    {
        return ['page' => $this->testimonials->search($command), ...$this->testimonials->summary()];
    }
}
