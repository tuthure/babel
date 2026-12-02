<?php

declare(strict_types=1);

namespace App\Http\Requests\Collection;

use Illuminate\Foundation\Http\FormRequest;

final class OrdonnerPagesCollectionRequest extends FormRequest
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
            'pages' => ['present', 'array'],
            'pages.*.adresse' => ['required', 'string'],
            'pages.*.bibliotheque' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
