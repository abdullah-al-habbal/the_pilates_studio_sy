<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Records\Screen;
use App\Records\ScreenRegistry;
use Illuminate\Support\Facades\Gate;

/** The records screen in the address, and its permission. */
trait NamesRecordsScreen
{
    public function screen(): Screen
    {
        return app(ScreenRegistry::class)->find((string) $this->route('screen')) ?? abort(404);
    }

    public function authorize(): bool
    {
        return Gate::allows($this->screen()->gate());
    }
}
