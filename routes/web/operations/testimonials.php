<?php

declare(strict_types=1);

// filePath: routes/web/operations/testimonials.php

use App\Http\Actions\Web\Admin\Operations\Testimonials\BulkDeleteTestimonialsAction;
use App\Http\Actions\Web\Admin\Operations\Testimonials\DeleteTestimonialAction;
use App\Http\Actions\Web\Admin\Operations\Testimonials\ListTestimonialsAction;
use App\Http\Actions\Web\Admin\Operations\Testimonials\MoveTestimonialAction;
use App\Http\Actions\Web\Admin\Operations\Testimonials\SaveTestimonialAction;
use App\Http\Actions\Web\Admin\Operations\Testimonials\SetTestimonialVisibilityAction;
use App\Http\Actions\Web\Admin\Operations\Testimonials\ShowTestimonialAction;
use Illuminate\Support\Facades\Route;

Route::prefix('testimonials')->name('testimonials.')->group(function (): void {
    Route::get('/', ListTestimonialsAction::class)->name('index');
    Route::post('/', SaveTestimonialAction::class)->name('store');
    Route::post('/bulk-delete', BulkDeleteTestimonialsAction::class)->name('bulk-destroy');
    Route::get('/{testimonialId}', ShowTestimonialAction::class)->whereNumber('testimonialId')->name('show');
    Route::post('/{testimonialId}', SaveTestimonialAction::class)->whereNumber('testimonialId')->name('update');
    Route::post('/{testimonialId}/move', MoveTestimonialAction::class)->whereNumber('testimonialId')->name('move');
    Route::post('/{testimonialId}/visibility', SetTestimonialVisibilityAction::class)->whereNumber('testimonialId')->name('visibility');
    Route::delete('/{testimonialId}', DeleteTestimonialAction::class)->whereNumber('testimonialId')->name('destroy');
});
