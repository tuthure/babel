<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

final class InscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ];
    }
}
