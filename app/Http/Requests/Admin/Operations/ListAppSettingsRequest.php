<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\ListAppSettingsCommand;
use App\Services\AppSetting\SettingCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ListAppSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('settings.manage');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', 'string', Rule::in(SettingCatalog::GROUPS)],
        ];
    }

    public function toCommand(): ListAppSettingsCommand
    {
        return new ListAppSettingsCommand(
            search: (string) $this->validated('search'),
            group: $this->validated('group'),
        );
    }
}
