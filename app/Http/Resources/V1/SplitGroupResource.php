<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Splits\Models\SplitEntry;
use App\Domain\Splits\Models\SplitGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SplitGroup
 */
final class SplitGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'currency' => $this->currency,
            'bearer_type' => $this->bearer_type,
            'bearer_subaccount_id' => $this->bearer_subaccount_id,
            'entries' => $this->entries->map(fn (SplitEntry $e) => [
                'id' => $e->id,
                'subaccount_id' => $e->subaccount_id,
                'mode' => $e->mode,
                'value' => (int) $e->value,
                'label' => $e->label,
                'sort_order' => $e->sort_order,
            ])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
