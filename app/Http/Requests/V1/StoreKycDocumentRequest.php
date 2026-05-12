<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreKycDocumentRequest extends FormRequest
{
    public const KINDS = [
        'government_id',
        'utility_bill',
        'selfie',
        'cac_certificate',
        'memart',
        'bank_statement',
        'platform_agreement',
    ];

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
            'kind' => ['required', Rule::in(self::KINDS)],
            'file' => ['required', 'file', 'max:8192', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.max' => 'File must be 8 MB or smaller.',
            'file.mimetypes' => 'Only JPEG, PNG, WebP, or PDF uploads are accepted.',
        ];
    }
}
