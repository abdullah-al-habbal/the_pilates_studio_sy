<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Currencies\Pages;

use App\Exceptions\FinancialRuleException;
use App\Filament\Admin\Resources\Currencies\CurrencyResource;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExchangeRateService;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\EditRecord\Concerns\Translatable;

class EditCurrency extends EditRecord
{
    use Translatable;

    protected static string $resource = CurrencyResource::class;

    /**
     * A rate change goes through ExchangeRateService (admin + main_admin only, reason required,
     * audit row written). Other fields save normally.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $reason = $data['rate_change_reason'] ?? null;
        unset($data['rate_change_reason']);

        if (! array_key_exists('exchange_rate', $data)) {
            return $data;
        }

        $stored = ExactMath::storedRate($this->record->getRawOriginal('exchange_rate'));

        try {
            $requested = ExactMath::normalizeRate($data['exchange_rate']);
        } catch (FinancialRuleException $e) {
            $this->failRateChange($e->getMessage());
        }

        if ($requested === $stored) {
            unset($data['exchange_rate']);

            return $data;
        }

        try {
            app(ExchangeRateService::class)->updateRate($this->record, $requested, auth()->user(), $reason, request()->ip());
        } catch (FinancialRuleException $e) {
            $this->failRateChange($e->getMessage());
        }

        unset($data['exchange_rate']);

        return $data;
    }

    private function failRateChange(string $message): never
    {
        Notification::make()->title('Exchange rate not changed')->body($message)->danger()->send();

        $this->halt();
    }

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
