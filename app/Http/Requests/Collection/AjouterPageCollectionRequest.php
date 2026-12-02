<?php

declare(strict_types=1);

namespace App\Http\Requests\Collection;

use Illuminate\Foundation\Http\FormRequest;

final class AjouterPageCollectionRequest extends FormRequest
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
            'adresse' => ['required', 'string'],
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'position' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
