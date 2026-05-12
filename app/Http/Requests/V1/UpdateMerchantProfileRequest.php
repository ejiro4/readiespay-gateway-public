<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMerchantProfileRequest extends FormRequest
{
    /** Types a merchant may self-select; mda/bank require manual provisioning. */
    public const SELF_SERVICE_TYPES = ['developer', 'sole_prop', 'ltd', 'aggregator'];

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
            'business_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'industry_mcc' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{4}$/'],
            'website' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'support_email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            'support_phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+?[1-9][0-9]{1,14}$/', 'max:32'],
            'expected_volume_band' => ['sometimes', 'nullable', Rule::in(['lt_5m', '5m_50m', '50m_500m', 'gt_500m'])],
            'type' => ['sometimes', 'string', Rule::in(self::SELF_SERVICE_TYPES)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if (! $this->has('type')) {
                return;
            }
            $user = $this->user();
            if (! $user instanceof MerchantUser) {
                return;
            }
            $merchant = $user->merchant;
            if ($merchant instanceof Merchant && $merchant->status !== 'sandbox') {
                $v->errors()->add('type', 'Business type can only be changed while the account is in sandbox.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'industry_mcc.regex' => 'The industry MCC must be exactly 4 digits.',
            'support_phone.regex' => 'The support phone must be E.164 format (e.g. +2348031234567).',
            'website.url' => 'The website must be a valid HTTPS URL.',
            'type.in' => 'That business type is not self-service. Contact support for MDA or bank partner setup.',
        ];
    }
}
