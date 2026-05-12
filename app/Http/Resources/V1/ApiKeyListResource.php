<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Merchants\Models\ApiKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApiKey
 */
final class ApiKeyListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'environment' => $this->environment,
            'type' => $this->key_type,
            // Publishable: full value. Secret: null — merchant must rotate to get a new plaintext.
            'key' => $this->key_type === 'publishable' ? $this->plaintext : null,
            'prefix' => $this->key_prefix,
            'last_four' => $this->last_four,
            'name' => $this->name,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
