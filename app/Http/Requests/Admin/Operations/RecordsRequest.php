<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Records\Screen;
use App\Records\ScreenRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Permission comes from the screen in the address; the subclasses add their rules. */
class RecordsRequest extends FormRequest
{
    public function screen(): Screen
    {
        return app(ScreenRegistry::class)->find((string) $this->route('screen')) ?? abort(404);
    }

    public function authorize(): bool
    {
        return Gate::allows($this->screen()->gate());
    }

    public function rules(): array
    {
        return [];
    }

    public function recordId(): ?int
    {
        $id = $this->route('recordId');

        return $id === null ? null : (int) $id;
    }
}
