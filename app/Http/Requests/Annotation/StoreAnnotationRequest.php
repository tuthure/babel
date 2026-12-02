<?php

declare(strict_types=1);

namespace App\Http\Requests\Annotation;

use Illuminate\Foundation\Http\FormRequest;

final class StoreAnnotationRequest extends FormRequest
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
            'contenu' => ['required', 'string', 'max:2000'],
            'est_publique' => ['required', 'boolean'],
        ];
    }
}
