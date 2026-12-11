<?php

declare(strict_types=1);

namespace App\Handlers\Finance;

use App\Commands\Finance\UpdateExchangeRateCommand;
use App\Exceptions\FinancialRuleException;
use App\Models\Currency;
use App\Models\User;
use App\Services\Finance\Payments\ExchangeRateService;

final readonly class UpdateExchangeRateHandler
{
    public function __construct(private ExchangeRateService $rates) {}

    /**
     * @throws FinancialRuleException
     */
    public function handle(UpdateExchangeRateCommand $command): Currency
    {
        $currency = Currency::query()->whereKey($command->currencyId)->where('is_active', true)->first();

        if ($currency === null) {
            throw new FinancialRuleException(FinancialRuleException::CURRENCY_INACTIVE, 'The selected currency is not available.');
        }

        return $this->rates->updateRate(
            $currency,
            $command->rate,
            User::query()->findOrFail($command->actorId),
            $command->expectedRate,
            $command->ip,
        );
    }
}
