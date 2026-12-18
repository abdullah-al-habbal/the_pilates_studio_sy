<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AppSettings\Schemas;

use App\Enums\AppSettings\AppSettingTypeEnum;
use App\Models\AppSetting;
use App\Support\Uploads\UploadLimit;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class AppSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Disabled fields leave getState(), and the language switcher refills the form from
                // getState(): fall back to the record so key and type survive a language switch.
                TextInput::make('key')
                    ->formatStateUsing(fn (?AppSetting $record, $state) => $state ?? $record?->key)
                    ->disabled()
                    ->required()
                    ->unique(ignoreRecord: true),
                Select::make('type')
                    ->options([
                        'string' => 'String',
                        'boolean' => 'Boolean',
                        'number' => 'Number',
                        'image' => 'Image',
                        'json' => 'JSON',
                        'hex_color' => 'Hex Color',
                    ])
                    ->formatStateUsing(fn (?AppSetting $record, $state) => $state ?? $record?->type?->value)
                    ->disabled()
                    ->required(),
                Textarea::make('value')
                    ->label('Value')
                    ->visible(fn ($get) => ! in_array($get('type'), ['image', 'boolean']))
                    ->required(fn ($get) => ! in_array($get('type'), ['image', 'boolean']))
                    ->rules([
                        fn ($get) => $get('type') === 'json' ? 'json' : '',
                        fn ($get) => $get('type') === 'number' ? 'numeric' : '',
                    ])
                    ->helperText(fn ($get) => match ($get('type')) {
                        'json' => 'Enter a valid JSON string, e.g. {"en":"Welcome","ar":"مرحباً"}. Translate by adding language keys.',
                        'number' => 'Enter a numeric value.',
                        default => 'Enter a text value.',
                    }),
                Select::make('value')
                    ->label('Value')
                    ->options([
                        'true' => 'True',
                        'false' => 'False',
                    ])
                    ->visible(fn ($get) => $get('type') === 'boolean')
                    ->required(fn ($get) => $get('type') === 'boolean'),
                FileUpload::make('uploaded_image')
                    ->label('Image')
                    ->disk('public')
                    ->directory('app-settings')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(UploadLimit::IMAGE_KILOBYTES)
                    ->visible(fn ($get) => $get('type') === 'image')
                    ->required(fn ($get) => $get('type') === 'image')
                    ->dehydrated(false)
                    ->afterStateUpdated(function (callable $set, $state) {
                        if ($state) {
                            $set('value', $state);
                        }
                    })
                    ->afterStateHydrated(function (callable $set, $record) {
                        if ($record?->type === AppSettingTypeEnum::IMAGE) {
                            $set('uploaded_image', $record->value);
                        }
                    }),
                ColorPicker::make('value')
                    ->label('Color')
                    ->visible(fn ($get) => $get('type') === 'hex_color')
                    ->required(fn ($get) => $get('type') === 'hex_color'),
                // Translatable: the locale switcher in the page header picks the language being edited.
                Textarea::make('description')
                    ->label('Description (optional)')
                    ->helperText('Shown to clients in the app. Use the language switcher above to edit English and Arabic.')
                    ->rows(2)
                    ->maxLength(255),
            ]);
    }
}
