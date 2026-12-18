<?php

namespace App\Http\Requests\Admin;

/** Pełna edycja filmu; opcjonalne isActive przywraca film z archiwum (rozszerzenie: dokumentacja opisuje tylko archiwizację). */
class UpdateMovieRequest extends StoreMovieRequest
{
    public function rules(): array
    {
        return parent::rules() + ['isActive' => ['nullable', 'boolean']];
    }
}
