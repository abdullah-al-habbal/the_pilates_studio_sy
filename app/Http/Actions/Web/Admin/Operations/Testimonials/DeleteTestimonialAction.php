<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Testimonials;

use App\Handlers\Admin\Operations\DeleteTestimonialHandler;
use App\Http\Requests\Admin\Operations\TestimonialRequest;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

final readonly class DeleteTestimonialAction
{
    use ApiResponseTrait;

    public function __construct(
        private DeleteTestimonialHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(TestimonialRequest $request, int $testimonialId): JsonResponse
    {
        try {
            $this->handler->handle($testimonialId, (int) $request->user()->id);

            return $this->success(message: __('dashboard.operations_ui.testimonials.deleted'));
        } catch (ModelNotFoundException) {
            return $this->notFound(__('dashboard.operations_ui.testimonials.errors.gone'));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - DeleteTestimonial failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.testimonials.errors.failed'), status: 500);
        }
    }
}
