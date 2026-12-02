<?php

declare(strict_types=1);

namespace App\Http\Requests\Profil;

use Illuminate\Foundation\Http\FormRequest;

final class SupprimerProfilRequest extends FormRequest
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
            'mot_de_passe' => ['required', 'string', 'min:1'],
        ];
    }
}
