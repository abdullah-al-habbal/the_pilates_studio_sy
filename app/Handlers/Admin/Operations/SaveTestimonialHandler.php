<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\SaveTestimonialCommand;
use App\Exceptions\TestimonialConflictException;
use App\Models\Testimonial;
use App\Repositories\Eloquent\Testimonial\TestimonialEloquentRepository;
use App\Services\Log\LoggingService;
use App\Services\Testimonial\TestimonialFields;
use App\Services\Testimonial\TestimonialPhotoStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class SaveTestimonialHandler
{
    public function __construct(
        private TestimonialEloquentRepository $testimonials,
        private TestimonialPhotoStore $photos,
        private LoggingService $logger,
    ) {}

    /** @throws TestimonialConflictException */
    public function handle(SaveTestimonialCommand $command): Testimonial
    {
        // The file goes in first: a row must never point at a file that was not stored.
        $newPath = $command->photo === null ? null : $this->photos->store($command->photo);

        try {
            [$testimonial, $oldPath] = DB::transaction(fn (): array => $this->save($command, $newPath));
        } catch (\Throwable $e) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }

            throw $e;
        }

        if ($oldPath !== $testimonial->avatar) {
            $this->photos->discard($oldPath);
        }

        $this->logger->info('Testimonial saved', ['testimonial_id' => $testimonial->id, 'actor_id' => $command->actorId]);

        return $testimonial;
    }

    /** @return array{0: Testimonial, 1: string|null} the saved row and the photo it had before */
    private function save(SaveTestimonialCommand $command, ?string $newPath): array
    {
        if ($command->testimonialId === null) {
            $testimonial = $this->testimonials->newModel();
            $testimonial->sort_order = $this->testimonials->nextSortOrder();
        } else {
            $testimonial = $this->testimonials->findForUpdateOrFail($command->testimonialId);

            if (! hash_equals(TestimonialFields::version($testimonial), (string) $command->version)) {
                throw new TestimonialConflictException($testimonial);
            }
        }

        $oldPath = $testimonial->avatar;

        foreach (TestimonialFields::LOCALES as $locale) {
            $testimonial->setTranslation('name', $locale, $command->name[$locale]);
            $testimonial->setTranslation('quote', $locale, $command->quote[$locale]);
        }

        // No role at all is stored as NULL, as Filament did.
        $role = array_filter($command->role, fn (?string $text): bool => filled($text));
        $others = array_diff_key($testimonial->getTranslations('role'), array_flip(TestimonialFields::LOCALES));
        $role += $others;

        if ($role === []) {
            $testimonial->setRawAttributes(['role' => null] + $testimonial->getAttributes());
        } else {
            $testimonial->replaceTranslations('role', $role);
        }

        $testimonial->rating = $command->rating;
        $testimonial->is_active = $command->isActive;

        if ($newPath !== null) {
            $testimonial->avatar = $newPath;
        } elseif ($command->removePhoto) {
            $testimonial->avatar = null;
        }

        $this->testimonials->save($testimonial);

        return [$testimonial, $oldPath];
    }
}
