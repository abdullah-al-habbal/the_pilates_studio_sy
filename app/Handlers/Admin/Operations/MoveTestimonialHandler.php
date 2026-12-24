<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\Testimonial;
use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/** One step up or down in the website order. The rows are numbered 1, 2, 3… so that equal numbers cannot block a move. */
final readonly class MoveTestimonialHandler
{
    public function __construct(private TestimonialEloquentRepository $testimonials) {}

    /** @param 'up'|'down' $direction */
    public function handle(int $testimonialId, string $direction): void
    {
        DB::transaction(function () use ($testimonialId, $direction): void {
            $locked = $this->testimonials->allOrderedForUpdate();
            $rows = $locked->values()->all();
            $from = $locked->values()->search(fn (Testimonial $row): bool => $row->id === $testimonialId);

            if ($from === false) {
                throw (new ModelNotFoundException)->setModel(Testimonial::class, [$testimonialId]);
            }

            $to = $direction === 'up' ? $from - 1 : $from + 1;

            if (! isset($rows[$to])) {
                return;
            }

            [$rows[$from], $rows[$to]] = [$rows[$to], $rows[$from]];

            foreach ($rows as $index => $row) {
                if ($row->sort_order !== $index + 1) {
                    $row->sort_order = $index + 1;
                    $this->testimonials->save($row);
                }
            }
        });
    }
}
