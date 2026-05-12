<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class RejectKycSubmissionRequest extends FormRequest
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
            'reasons' => ['required', 'array', 'min:1'],
            'reasons.*.field' => ['sometimes', 'nullable', 'string', 'max:64'],
            'reasons.*.message' => ['required', 'string', 'max:500'],
            'needs_corrections' => ['sometimes', 'boolean'],
        ];
    }
}
