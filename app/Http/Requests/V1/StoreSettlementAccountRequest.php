<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

final class StoreSettlementAccountRequest extends FormRequest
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
            'nuban' => ['required', 'string', 'size:10', 'regex:/^[0-9]{10}$/'],
            'bank_code' => ['required', 'string', 'regex:/^[0-9]{3,6}$/'],
            'bank_name' => ['sometimes', 'string', 'max:255'],
            'account_name' => ['sometimes', 'string', 'max:255'],
            'label' => ['sometimes', 'nullable', 'string', 'max:128'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
