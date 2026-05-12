<?php

declare(strict_types=1);

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreSplitGroupRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:128'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'bearer_type' => ['required', Rule::in(['account', 'subaccount', 'all'])],
            'bearer_subaccount_id' => ['nullable', 'integer', 'required_if:bearer_type,subaccount'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.subaccount_id' => ['required', 'integer'],
            'entries.*.mode' => ['required', Rule::in(['percentage', 'flat'])],
            'entries.*.value' => ['required', 'integer', 'min:1'],
            'entries.*.label' => ['sometimes', 'nullable', 'string', 'max:128'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $entries = $this->input('entries', []);
            if (! is_array($entries)) {
                return;
            }

            // Subaccount ids must be unique across entries.
            $ids = array_column($entries, 'subaccount_id');
            if (count($ids) !== count(array_unique($ids))) {
                $v->errors()->add('entries', 'Each subaccount can only appear once per split group.');
            }

            // Percentage entries must sum to ≤ 10000 bps (100%).
            $percentageSum = 0;
            foreach ($entries as $e) {
                if (($e['mode'] ?? null) === 'percentage') {
                    $percentageSum += (int) ($e['value'] ?? 0);
                }
            }
            if ($percentageSum > 10000) {
                $v->errors()->add('entries', 'Percentage allocations exceed 100% ('.$percentageSum.' bps).');
            }
        });
    }
}
