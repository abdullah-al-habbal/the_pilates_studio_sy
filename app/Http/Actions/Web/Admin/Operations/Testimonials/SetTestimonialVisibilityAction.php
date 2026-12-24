<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Testimonials;

use App\Handlers\Admin\Operations\SetTestimonialVisibilityHandler;
use App\Http\Requests\Admin\Operations\SetTestimonialVisibilityRequest;
use App\Http\Resources\Admin\Operations\TestimonialResource;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

final readonly class SetTestimonialVisibilityAction
{
    use ApiResponseTrait;

    public function __construct(
        private SetTestimonialVisibilityHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(SetTestimonialVisibilityRequest $request, int $testimonialId): JsonResponse
    {
        try {
            $testimonial = $this->handler->handle($testimonialId, $request->boolean('is_active'));

            return $this->success(new TestimonialResource($testimonial), message: __('dashboard.operations_ui.testimonials.saved'));
        } catch (ModelNotFoundException) {
            return $this->notFound(__('dashboard.operations_ui.testimonials.errors.gone'));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - SetTestimonialVisibility failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.testimonials.errors.failed'), status: 500);
        }
    }
}
