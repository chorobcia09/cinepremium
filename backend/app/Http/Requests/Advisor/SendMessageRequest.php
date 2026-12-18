<?php

namespace App\Http\Requests\Advisor;

use Illuminate\Foundation\Http\FormRequest;

/** wiadomość_do_AI = 1{znak}; górna granica długości z config/advisor.php (ochrona przed nadużyciem). */
class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['message' => ['required', 'string', 'max:'.config('advisor.max_message_length')]];
    }

    public function attributes(): array
    {
        return ['message' => 'wiadomość'];
    }
}
