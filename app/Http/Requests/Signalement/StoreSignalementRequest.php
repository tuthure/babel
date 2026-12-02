<?php

declare(strict_types=1);

namespace App\Http\Requests\Signalement;

use Illuminate\Foundation\Http\FormRequest;

final class StoreSignalementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', 'in:annotation,collection,lien_court'],
            'cible.id' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) && ! is_int($value)) {
                        $fail("L'identifiant de la cible est invalide.");
                    }
                },
            ],
            'motif' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motif.required' => 'Le motif doit comporter entre 1 et 500 caractères.',
            'motif.max' => 'Le motif doit comporter entre 1 et 500 caractères.',
        ];
    }
}
