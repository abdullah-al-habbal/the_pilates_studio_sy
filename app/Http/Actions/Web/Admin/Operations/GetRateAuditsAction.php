<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations;

use App\Models\ExchangeRateAudit;
use App\Models\RateOverrideAudit;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Rate-change and per-payment override audits. Admin and main_admin only.
 */
final readonly class GetRateAuditsAction
{
    use ApiResponseTrait;

    public function __invoke(): JsonResponse
    {
        if (! Gate::allows('finance.view-rate-audits')) {
            return $this->forbidden('Only administrators can view rate audits.');
        }

        return $this->success(data: [
            'rate_changes' => ExchangeRateAudit::query()->latest('id')->limit(50)->get()->toArray(),
            'overrides' => RateOverrideAudit::query()->with('currency:id,code')->latest('id')->limit(50)->get()->toArray(),
        ]);
    }
}
