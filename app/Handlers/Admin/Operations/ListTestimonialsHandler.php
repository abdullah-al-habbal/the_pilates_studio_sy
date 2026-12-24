<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\ListTestimonialsCommand;
use App\Models\Testimonial;
use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use App\Support\Operations\SearchText;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Searched in PHP, like the settings: SQL LIKE cannot ignore Arabic diacritics, and a studio has few testimonials.
 */
final readonly class ListTestimonialsHandler
{
    public const PER_PAGE = 20;

    public function __construct(private TestimonialEloquentRepository $testimonials) {}

    /** @return array{page: LengthAwarePaginator, firstId: int|null, lastId: int|null, total: int, shown: int} */
    public function handle(ListTestimonialsCommand $command): array
    {
        $all = $this->testimonials->allOrdered()->toBase();

        $found = $all
            ->when($command->status !== 'all', fn ($rows) => $rows->where('is_active', $command->status === 'shown'))
            ->when(trim($command->search) !== '', fn ($rows) => $rows->filter(
                fn (Testimonial $row): bool => SearchText::contains(implode(' ', [
                    ...array_values($row->getTranslations('name')),
                    ...array_values($row->getTranslations('role')),
                    ...array_values($row->getTranslations('quote')),
                ]), $command->search),
            ))
            ->when($command->sort !== 'order', fn ($rows) => $rows->sortBy([
                ['created_at', $command->sort === 'newest' ? 'desc' : 'asc'],
                ['id', $command->sort === 'newest' ? 'desc' : 'asc'],
            ]))
            ->values();

        // Deleting the last row of the last page must not leave an empty page.
        $page = min($command->page, max(1, (int) ceil($found->count() / self::PER_PAGE)));

        return [
            'page' => new LengthAwarePaginator($found->forPage($page, self::PER_PAGE)->values(), $found->count(), self::PER_PAGE, $page),
            'firstId' => $all->first()?->id,
            'lastId' => $all->last()?->id,
            'total' => $all->count(),
            'shown' => $all->where('is_active', true)->count(),
        ];
    }
}
