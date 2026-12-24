<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Exceptions\RecordRefusedException;
use App\Models\Currency;
use App\Models\User;
use App\Records\Field;
use App\Records\Screen;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExchangeRateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class CurrenciesScreen extends Screen
{
    /** The history of its own rate goes with a currency; any other row naming it blocks the delete. */
    private const OWN = ['exchange_rate_audits'];

    public function key(): string
    {
        return 'currencies';
    }

    public function group(): string
    {
        return 'system';
    }

    public function model(): string
    {
        return Currency::class;
    }

    public function searchable(): array
    {
        return ['code', 'name', 'symbol'];
    }

    public function sorts(): array
    {
        return [
            'code' => [$this->text('sort_code'), fn (Builder $query) => $query->orderBy('code')],
            'rate' => [$this->text('sort_rate'), fn (Builder $query) => $query->orderBy('exchange_rate')],
            'decimals' => [$this->text('sort_decimals'), fn (Builder $query) => $query->orderBy('decimal_places')->orderBy('code')],
        ] + parent::sorts() + ['updated' => [$this->text('sort_updated'), fn (Builder $query) => $query->latest('updated_at')]];
    }

    private function isBase(?Model $record): bool
    {
        return $record !== null && app(ExchangeRateService::class)->isBase($record);
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'name'),
            'subtitle' => $record->code . ' · ' . $record->symbol,
            'badges' => [
                [$this->text($record->is_active ? 'on' : 'off'), $record->is_active ? 'success' : 'muted'],
                ...($this->isBase($record) ? [[$this->text('base'), 'info']] : []),
            ],
            'lines' => [[$this->text('rate'), number_format((float) $record->exchange_rate, 4)]],
        ];
    }

    public function fields(?Model $record): array
    {
        $base = $this->isBase($record);
        $mayChangeRate = Gate::allows('finance.override-rates');

        return [
            Field::make('text', 'code', $this->text('code'))->required()->max(3)->disabled($base)->hint($this->text('code_hint'))
                ->rules(['alpha', 'size:3', Rule::unique('currencies', 'code')->ignore($record?->getKey())]),
            Field::make('text', 'name', $this->text('name'))->localized()->required()->max(100),
            Field::make('text', 'symbol', $this->text('symbol'))->required()->max(10),
            Field::make('number', 'decimal_places', $this->text('decimals'))->required()->default(2)->rules(['integer', 'min:0', 'max:4']),
            Field::make('number', 'exchange_rate', $this->text('rate'))->required()->default(1)->disabled($base || ($record !== null && ! $mayChangeRate))
                ->rules(['min:0.0001'])->hint($this->text($base ? 'base_hint' : 'rate_hint', ['base' => strtoupper((string) config('currency.base_currency'))])),
            Field::make('toggle', 'is_active', $this->text('enabled'))->default(true),
        ];
    }

    public function values(Model $record): array
    {
        return ['exchange_rate' => (float) $record->exchange_rate] + parent::values($record);
    }

    /** A new rate for an existing currency goes through ExchangeRateService, which checks and audits it. */
    public function save(?Model $record, array $data, User $actor): Model
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }

        if ($this->isBase($record) && ! ($data['is_active'] ?? true)) {
            throw new RecordRefusedException($this->text('base_stays_on'));
        }

        if ($record === null) {
            $data['exchange_rate'] = (float) ExactMath::normalizeRate($data['exchange_rate']);

            return parent::save(null, $data, $actor);
        }

        $rate = $data['exchange_rate'] ?? null;
        unset($data['exchange_rate']);
        $saved = parent::save($record, $data, $actor);

        if ($rate !== null && ExactMath::normalizeRate($rate) !== ExactMath::storedRate($saved->getRawOriginal('exchange_rate'))) {
            $saved = app(ExchangeRateService::class)->updateRate($saved, $rate, $actor, ip: request()->ip());
        }

        return $saved;
    }

    public function canDelete(Model $record): bool|string
    {
        if ($this->isBase($record)) {
            return $this->text('delete_base');
        }

        foreach (Schema::getTables(schema: DB::getDatabaseName()) as $table) {
            $name = $table['name'];

            if (! in_array($name, self::OWN, true) && Schema::hasColumn($name, 'currency_id') && DB::table($name)->where('currency_id', $record->getKey())->exists()) {
                return $this->text('delete_used');
            }
        }

        return true;
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('name'), $this->translated($record, 'name')],
                [$this->text('code'), $record->code],
                [$this->text('symbol'), $record->symbol],
                [$this->text('rate'), number_format((float) $record->exchange_rate, 4)],
                [$this->text('decimals'), (string) $record->decimal_places],
                [$this->text('enabled'), $this->common($record->is_active ? 'yes' : 'no')],
            ]],
            $this->timestamps($record),
        ]];
    }
}
