<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Records;

use App\Exceptions\DomainException;
use App\Exceptions\FinancialRuleException;
use App\Exceptions\RecordConflictException;
use App\Services\Log\LoggingService;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** The same answers for every records action: rules 422, conflicts 409, gone 404, the rest logged and 500. */
trait RespondsToRecords
{
    use ApiResponseTrait;

    /** @param \Closure(): JsonResponse $work */
    private function respond(\Closure $work): JsonResponse
    {
        try {
            return $work();
        } catch (ValidationException|HttpExceptionInterface|HttpResponseException $e) {
            throw $e;
        } catch (RecordConflictException $e) {
            return $this->error('RECORD_CONFLICT', $e->getMessage(), 409);
        } catch (DomainException $e) {
            return $this->error('RECORD_REFUSED', $e->getMessage(), 422);
        } catch (FinancialRuleException $e) {
            return $this->error($e->errorCode, $e->getMessage(), 422, $e->context);
        } catch (ModelNotFoundException) {
            return $this->notFound(__('dashboard.operations_ui.records.errors.gone'));
        } catch (\Throwable $e) {
            app(LoggingService::class)->error('Operations - ' . class_basename($this) . ' failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.records.errors.failed'), status: 500);
        }
    }
}
