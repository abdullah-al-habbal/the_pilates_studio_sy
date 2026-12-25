<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Http\Requests\Admin\Operations\CheckClientContactRequest;
use App\Repositories\Eloquent\User\UserEloquentRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/** Whether a phone number or an email address is still free for a new client: said while it is being typed. */
final readonly class CheckClientContactAction
{
    use ApiResponseTrait;

    public function __construct(private UserEloquentRepository $users) {}

    public function __invoke(CheckClientContactRequest $request): JsonResponse
    {
        try {
            return $this->success([
                'available' => ! $this->users->existsByFieldWithoutDeleted($request->validated('field'), $request->validated('value')),
            ]);
        } catch (\Throwable $e) {
            Log::error('Operations - CheckClientContact failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->error(message: __('dashboard.operations_ui.records.errors.failed'), status: 500);
        }
    }
}
