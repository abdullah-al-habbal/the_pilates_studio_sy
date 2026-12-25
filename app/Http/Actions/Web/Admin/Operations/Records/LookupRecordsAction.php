<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Records;

use App\Http\Requests\Admin\Operations\LookupRecordsRequest;
use Illuminate\Http\JsonResponse;

/** One page of a long list, for the pickers in filters and forms. */
final readonly class LookupRecordsAction
{
    use RespondsToRecords;

    public function __invoke(LookupRecordsRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): JsonResponse {
            $found = $request->lookup()->page((string) $request->validated('search'), (int) ($request->validated('page') ?? 1));

            return $this->success(data: $found['items'], meta: ['has_more' => $found['more']]);
        });
    }
}
