<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Auth;

use App\Commands\Admin\Auth\UpdateProfileCommand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessOperations() === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Whoever finds the browser open must not be able to take the account over.
        $changesSignIn = $this->filled('password') || $this->input('email') !== $this->user()->email;

        return [
            'fullname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->where('is_active', 1)->ignore($this->user()->id)],
            'password' => ['nullable', 'string', 'max:255', 'confirmed', Password::defaults()],
            'current_password' => $changesSignIn ? ['required', 'string', 'current_password'] : ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'fullname' => __('dashboard.operations_ui.profile.fullname'),
            'email' => __('dashboard.operations_ui.auth.email'),
            'password' => __('dashboard.operations_ui.profile.new_password'),
            'current_password' => __('dashboard.operations_ui.profile.current_password'),
        ];
    }

    public function toCommand(): UpdateProfileCommand
    {
        return new UpdateProfileCommand(
            user: $this->user(),
            fullname: $this->validated('fullname'),
            email: $this->validated('email'),
            newPassword: $this->validated('password'),
        );
    }
}
