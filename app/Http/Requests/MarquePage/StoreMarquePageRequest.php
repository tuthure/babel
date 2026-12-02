<?php

declare(strict_types=1);

namespace App\Http\Requests\MarquePage;

use Illuminate\Foundation\Http\FormRequest;

final class StoreMarquePageRequest extends FormRequest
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
            'titre' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
