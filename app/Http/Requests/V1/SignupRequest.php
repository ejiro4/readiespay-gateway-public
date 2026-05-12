<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SignupRequest extends FormRequest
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
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique(MerchantUser::class, 'email'),
            ],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'accepted_tos' => ['required', 'accepted'],
        ];
    }
}
