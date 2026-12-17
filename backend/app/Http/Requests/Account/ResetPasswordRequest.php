<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/** żądanie_konta = "nowe_hasło" + ciąg_tokenu + hasło + powtórzenie_hasła (FR-AUTH-12). */
class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'passwordConfirmation' => ['required', 'string', 'same:password'],
        ];
    }
}
