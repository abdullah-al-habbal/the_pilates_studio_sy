<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Testimonials;

use App\Exceptions\TestimonialConflictException;
use App\Handlers\Admin\Operations\SaveTestimonialHandler;
use App\Http\Requests\Admin\Operations\SaveTestimonialRequest;
use App\Http\Resources\Admin\Operations\TestimonialResource;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

/** Add (no id) and edit. 409 TESTIMONIAL_CONFLICT returns the testimonial as it is now. */
final readonly class SaveTestimonialAction
{
    use ApiResponseTrait;

    public function __construct(
        private SaveTestimonialHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(SaveTestimonialRequest $request): JsonResponse
    {
        try {
            $command = $request->toCommand();
            $testimonial = new TestimonialResource($this->handler->handle($command));
            $message = __('dashboard.operations_ui.testimonials.saved');

            return $command->testimonialId === null
                ? $this->success($testimonial, message: $message, status: 201)
                : $this->success($testimonial, message: $message);
        } catch (TestimonialConflictException $e) {
            return $this->error($e::CODE, $e->getMessage(), 409, ['current' => new TestimonialResource($e->current)]);
        } catch (ModelNotFoundException) {
            return $this->notFound(__('dashboard.operations_ui.testimonials.errors.gone'));
        } catch (\Throwable $e) {
            $this->logger->error('Operations - SaveTestimonial failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.testimonials.errors.failed'), status: 500);
        }
    }
}
