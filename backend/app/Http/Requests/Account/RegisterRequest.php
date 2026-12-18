<?php

namespace App\Http\Requests\Account;

use App\Services\Account\AccountService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * dane_rejestracji = first_name + last_name + email + hasło + powtórzenie_hasła + akceptacja_regulaminu
 * (FR-AUTH-01…04; długości z 6.4).
 */
class RegisterRequest extends FormRequest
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
            'passwordConfirmation' => ['required', 'string', 'same:password'],
            'acceptTerms' => ['accepted'],
        ];
    }
}
