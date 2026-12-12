<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Client;

use App\Handlers\Admin\Operations\GetClientWaitlistsHandler;
use App\Http\Requests\Admin\Operations\GetClientWaitlistsRequest;
use App\Http\Resources\Admin\Operations\ClientWaitlistEntryResource;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

final readonly class ClientWaitlistsAction
{
    use ApiResponseTrait;

    public function __construct(
        private GetClientWaitlistsHandler $handler,
    ) {}

    public function __invoke(GetClientWaitlistsRequest $request, int $userId): JsonResponse
    {
        try {
            $result = $this->handler->handle($userId);

            return $this->success(
                data: [
                    'live' => ClientWaitlistEntryResource::collection($result['live'])->resolve(),
                    'history' => ClientWaitlistEntryResource::collection($result['history'])->resolve(),
                ],
                message: 'Client waitlists retrieved successfully.',
            );
        } catch (\Throwable $e) {
            Log::error('Operations - ClientWaitlists failed: ' . $e->getMessage(), [
                'exception' => $e,
                'user_id' => $userId,
            ]);

            return $this->error(message: 'Failed to retrieve client waitlists.');
        }
    }
}
