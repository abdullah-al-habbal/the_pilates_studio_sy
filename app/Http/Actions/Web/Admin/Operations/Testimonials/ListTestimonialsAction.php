<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Testimonials;

use App\Handlers\Admin\Operations\ListTestimonialsHandler;
use App\Http\Requests\Admin\Operations\ListTestimonialsRequest;
use App\Http\Resources\Admin\Operations\TestimonialResource;
use App\Services\Log\LoggingService;
use App\Services\Testimonial\TestimonialFields;
use App\Support\Uploads\UploadLimit;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

final readonly class ListTestimonialsAction
{
    use ApiResponseTrait;

    public function __construct(
        private ListTestimonialsHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(ListTestimonialsRequest $request): JsonResponse
    {
        try {
            $result = $this->handler->handle($request->toCommand());
            $page = $result['page'];

            return $this->success(
                data: TestimonialResource::collection($page->items()),
                meta: [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total_pages' => $page->lastPage(),
                    'found' => $page->total(),
                    'total' => $result['total'],
                    'shown' => $result['shown'],
                    'first_id' => $result['firstId'],
                    'last_id' => $result['lastId'],
                    'limits' => [
                        'name' => TestimonialFields::NAME_MAX,
                        'role' => TestimonialFields::ROLE_MAX,
                        'quote' => TestimonialFields::QUOTE_MAX,
                        'photo_bytes' => UploadLimit::imageBytes(),
                        'photo_megabytes' => UploadLimit::imageMegabytes(),
                    ],
                ],
            );
        } catch (\Throwable $e) {
            $this->logger->error('Operations - ListTestimonials failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.testimonials.errors.failed'), status: 500);
        }
    }
}
