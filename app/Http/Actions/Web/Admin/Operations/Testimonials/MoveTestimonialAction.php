<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Testimonials;

use App\Handlers\Admin\Operations\MoveTestimonialHandler;
use App\Http\Requests\Admin\Operations\MoveTestimonialRequest;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

final readonly class MoveTestimonialAction
{
    use ApiResponseTrait;

    public function __construct(
        private MoveTestimonialHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(MoveTestimonialRequest $request, int $testimonialId): JsonResponse
    {
        try {
            $this->handler->handle($testimonialId, $request->validated('direction'));

            return $this->success();
        } catch (ModelNotFoundException) {
            return $this->notFound(__('dashboard.operations_ui.testimonials.errors.gone'));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - MoveTestimonial failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.testimonials.errors.failed'), status: 500);
        }
    }
}
