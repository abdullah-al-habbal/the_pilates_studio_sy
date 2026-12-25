<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use App\Enums\Api\ErrorCodeEnum;
use App\Exceptions\WaitlistException;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/** How every request of the Schedule screen answers when it cannot be done. */
trait RespondsToSchedule
{
    use ApiResponseTrait;

    /**
     * @param  array<string, mixed>  $context  for the log
     * @param  Closure(): JsonResponse  $run
     */
    private function answer(string $operation, array $context, Closure $run): JsonResponse
    {
        try {
            return $run();
        } catch (ValidationException $e) {
            return $this->unprocessable((string) collect($e->errors())->flatten()->first(), $e->errors());
        } catch (ModelNotFoundException) {
            return $this->notFound(__('dashboard.operations_ui.schedule.errors.gone'));
        } catch (WaitlistException $e) {
            // Staff see the rule in their own voice ("This client …"). What a class itself does not allow already reads
            // the same for both.
            $key = 'waitlist.admin.errors.' . $e->errorCode->value;
            $message = ! $e->hasCustomMessage && Lang::has($key) ? __($key, $e->replace) : $e->getMessage();

            return $this->error($e->errorCode, $message, $e->errorCode->getStatusCode(), ['waitlist' => [$message]] + ($e->conflict === [] ? [] : ['conflict' => $e->conflict]));
        } catch (Throwable $e) {
            Log::error("Operations - Schedule: {$operation} failed: " . $e->getMessage(), $context + ['actor_id' => auth()->id(), 'exception' => $e]);

            return $this->error(ErrorCodeEnum::INTERNAL_SERVER_ERROR, __('dashboard.operations_ui.records.errors.failed'), 500);
        }
    }
}
