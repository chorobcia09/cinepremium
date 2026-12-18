<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Services\Account\AccountService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** konto_personelu "utworzenie" = first_name + last_name + email + hasło + role ≠ Klient; walidacja jak przy rejestracji (PSPEC 1.0). */
class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => AccountService::normalizeEmail($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return [
            'firstName' => ['required', 'string', 'max:255'],
            'lastName' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'role' => ['required', Rule::in([UserRole::EntryStaff->value, UserRole::Admin->value])],
        ];
    }
}
