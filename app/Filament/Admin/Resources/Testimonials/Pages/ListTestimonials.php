<?php

namespace App\Filament\Admin\Resources\Testimonials\Pages;

use App\Filament\Admin\Resources\Testimonials\TestimonialResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use LaraZeus\SpatieTranslatable\Resources\Pages\ListRecords\Concerns\Translatable;

class ListTestimonials extends ListRecords
{
    use Translatable;

    protected static string $resource = TestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openInOperations')
                ->label(__('dashboard.operations_ui.settings.edit_in_operations'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(route('admin.operations.index') . '#testimonials'),
        ];
    }
}
