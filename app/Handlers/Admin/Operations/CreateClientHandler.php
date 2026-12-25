<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Enums\UserRoleEnum;
use App\Models\User;
use App\Repositories\Eloquent\User\UserEloquentRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final readonly class CreateClientHandler
{
    public function __construct(
        private UserEloquentRepository $userRepository,
    ) {}

    public function handle(
        string $fullname,
        string $phoneNumber,
        ?string $email,
        ?string $dateOfBirth,
        string $password,
    ): User {
        try {
            return $this->userRepository->create([
                'fullname' => $fullname,
                'phone_number' => $phoneNumber,
                'email' => $email,
                'date_of_birth' => $dateOfBirth,
                'password' => $password,
                'role' => UserRoleEnum::CUSTOMER->value,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Two people registered the same client at once: the form was checked before the other one was saved.
            $field = str_contains($e->getMessage(), 'users_email_active_unique') ? 'email' : 'phone_number';

            throw ValidationException::withMessages([
                $field => __('dashboard.operations_ui.clients.error_' . ($field === 'email' ? 'email' : 'phone') . '_taken'),
            ]);
        }
    }
}
