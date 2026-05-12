<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

final class StoreKycSubmissionRequest extends FormRequest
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
            'bvn' => ['required', 'string', 'regex:/^[0-9]{11}$/'],
            'documents' => ['required', 'array'],
            'documents.government_id' => ['required', 'array'],
            'documents.government_id.document_id' => ['required', 'string', 'uuid'],
            'documents.government_id.path' => ['required', 'string'],
            'documents.utility_bill' => ['required', 'array'],
            'documents.utility_bill.document_id' => ['required', 'string', 'uuid'],
            'documents.utility_bill.path' => ['required', 'string'],
            'documents.selfie' => ['required', 'array'],
            'documents.selfie.document_id' => ['required', 'string', 'uuid'],
            'documents.selfie.path' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'bvn.regex' => 'BVN must be exactly 11 digits.',
        ];
    }
}
