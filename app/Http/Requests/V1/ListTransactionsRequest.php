<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListTransactionsRequest extends FormRequest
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
            'status' => ['sometimes', Rule::in(['pending', 'posted', 'reversed', 'failed'])],
            'rail' => ['sometimes', Rule::in(['nip', 'card', 'ussd', 'qr', 'internal'])],
            'channel' => ['sometimes', Rule::in(['nip', 'card', 'ussd', 'qr', 'internal'])],
            'reference' => ['sometimes', 'string', 'max:128'],
            'customer_email' => ['sometimes', 'email:rfc'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
