<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreLtdKycSubmissionRequest extends FormRequest
{
    public const CAC_CLASSES = ['BN', 'LTD', 'PLC', 'LLP'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $class = $this->input('cac_class');
        $needsMemart = in_array($class, ['LTD', 'PLC', 'LLP'], true);

        $user = $this->user();
        $isAggregator = $user instanceof MerchantUser && $user->merchant?->type === 'aggregator';

        $rules = [
            'cac_class' => ['required', 'string', Rule::in(self::CAC_CLASSES)],
            'cac_number' => ['required', 'string', 'regex:/^[0-9]{1,12}$/'],
            'tin' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{8,15}$/'],

            'directors' => ['required', 'array', 'min:1', 'max:10'],
            'directors.*.name' => ['required', 'string', 'min:2', 'max:120'],
            'directors.*.bvn' => ['required', 'string', 'regex:/^[0-9]{11}$/'],

            'documents' => ['required', 'array'],
            'documents.cac_certificate' => ['required', 'array'],
            'documents.cac_certificate.document_id' => ['required', 'string', 'uuid'],
            'documents.cac_certificate.path' => ['required', 'string'],
            'documents.bank_statement' => ['required', 'array'],
            'documents.bank_statement.document_id' => ['required', 'string', 'uuid'],
            'documents.bank_statement.path' => ['required', 'string'],
            'documents.utility_bill' => ['required', 'array'],
            'documents.utility_bill.document_id' => ['required', 'string', 'uuid'],
            'documents.utility_bill.path' => ['required', 'string'],
        ];

        if ($needsMemart) {
            $rules['documents.memart'] = ['required', 'array'];
            $rules['documents.memart.document_id'] = ['required', 'string', 'uuid'];
            $rules['documents.memart.path'] = ['required', 'string'];
        }

        if ($isAggregator) {
            $rules['documents.platform_agreement'] = ['required', 'array'];
            $rules['documents.platform_agreement.document_id'] = ['required', 'string', 'uuid'];
            $rules['documents.platform_agreement.path'] = ['required', 'string'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cac_class.in' => 'CAC class must be BN, LTD, PLC, or LLP.',
            'cac_number.regex' => 'CAC number must be digits only (max 12).',
            'tin.regex' => 'TIN must be 8-15 digits.',
            'directors.min' => 'At least one director (or owner for BN) is required.',
            'directors.*.bvn.regex' => 'Director BVN must be exactly 11 digits.',
            'documents.memart.required' => 'MEMART is required for LTD, PLC, and LLP.',
            'documents.platform_agreement.required' => 'A signed platform agreement is required for aggregator accounts.',
        ];
    }
}
