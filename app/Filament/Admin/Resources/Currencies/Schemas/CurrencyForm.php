<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Currencies\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

class CurrencyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(3)
                            ->extraInputAttributes(['style' => 'text-transform: uppercase'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : strtoupper($state))
                            ->helperText('ISO 4217 code, e.g. USD, SYP'),
                        TextInput::make('symbol')
                            ->required()
                            ->maxLength(10)
                            ->helperText('e.g. $, ¥'),
                        TextInput::make('decimal_places')
                            ->numeric()
                            ->required()
                            ->default(2)
                            ->minValue(0)
                            ->maxValue(4),
                        TextInput::make('exchange_rate')
                            ->numeric()
                            ->required()
                            ->default(1.0)
                            ->minValue(0.0001)
                            ->step(0.0001)
                            ->live(onBlur: true)
                            ->disabled(fn (): bool => ! Gate::allows('finance.override-rates'))
                            ->helperText('Units of this currency per 1 base unit (max 4 decimals). Whole numbers keep every price payable in a single currency. Every change is audited.'),
                        Textarea::make('rate_change_reason')
                            ->label('Reason for the rate change')
                            ->rows(2)
                            ->maxLength(500)
                            ->dehydrated()
                            ->visible(fn ($livewire): bool => ($livewire->record ?? null) !== null)
                            ->helperText('Required when the exchange rate changes. Stored in the rate audit log.')
                            ->columnSpanFull(),
                    ]),
                TextInput::make('name')
                    ->required(),
                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
            ]);
    }
}
