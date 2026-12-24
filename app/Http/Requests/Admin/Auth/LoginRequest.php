<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Auth;

use App\Commands\Admin\Auth\LoginCommand;
use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'email' => __('dashboard.operations_ui.auth.email'),
            'password' => __('dashboard.operations_ui.auth.password'),
        ];
    }

    public function toCommand(): LoginCommand
    {
        return new LoginCommand(
            email: $this->validated('email'),
            password: $this->validated('password'),
            remember: $this->boolean('remember'),
            ip: (string) $this->ip(),
        );
    }
}
