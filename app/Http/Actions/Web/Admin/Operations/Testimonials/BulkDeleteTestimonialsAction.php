<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Testimonials;

use App\Handlers\Admin\Operations\DeleteTestimonialHandler;
use App\Http\Requests\Admin\Operations\BulkTestimonialsRequest;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

final readonly class BulkDeleteTestimonialsAction
{
    use ApiResponseTrait;

    public function __construct(
        private DeleteTestimonialHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(BulkTestimonialsRequest $request): JsonResponse
    {
        try {
            $deleted = $this->handler->handleMany($request->ids(), (int) $request->user()->id);

            return $this->success(['deleted' => $deleted], message: __('dashboard.operations_ui.testimonials.bulk_deleted'));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - BulkDeleteTestimonials failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.testimonials.errors.failed'), status: 500);
        }
    }
}
