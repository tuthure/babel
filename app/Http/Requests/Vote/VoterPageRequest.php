<?php

declare(strict_types=1);

namespace App\Http\Requests\Vote;

use Illuminate\Foundation\Http\FormRequest;

final class VoterPageRequest extends FormRequest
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
            'valeur' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== 1 && $value !== -1 && $value !== '1' && $value !== '-1') {
                        $fail('Le vote doit valoir 1 ou -1.');
                    }
                },
            ],
        ];
    }
}
