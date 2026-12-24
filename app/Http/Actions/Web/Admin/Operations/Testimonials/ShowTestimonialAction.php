<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Testimonials;

use App\Handlers\Admin\Operations\ShowTestimonialHandler;
use App\Http\Requests\Admin\Operations\TestimonialRequest;
use App\Http\Resources\Admin\Operations\TestimonialResource;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

final readonly class ShowTestimonialAction
{
    use ApiResponseTrait;

    public function __construct(
        private ShowTestimonialHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(TestimonialRequest $request, int $testimonialId): JsonResponse
    {
        try {
            return $this->success(new TestimonialResource($this->handler->handle($testimonialId)));
        } catch (ModelNotFoundException) {
            return $this->notFound(__('dashboard.operations_ui.testimonials.errors.gone'));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - ShowTestimonial failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.testimonials.errors.failed'), status: 500);
        }
    }
}
