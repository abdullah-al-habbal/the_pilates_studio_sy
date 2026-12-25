<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Http\Requests\Admin\Operations\ListPageRequest;
use App\Repositories\Eloquent\ClubExpenseCategory\ClubExpenseCategoryEloquentRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

final class GetExpenseCategoriesAction
{
    use ApiResponseTrait;

    public function __invoke(ListPageRequest $request, ClubExpenseCategoryEloquentRepository $categoryRepository): JsonResponse
    {
        return $this->success(data: $categoryRepository->searchNames($request->search(), $request->perPage()));
    }
}
