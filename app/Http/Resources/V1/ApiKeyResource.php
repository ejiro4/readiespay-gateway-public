<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Merchants\ValueObjects\IssuedApiKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IssuedApiKey
 */
final class ApiKeyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'environment' => $this->environment,
            'type' => $this->keyType,
            'key' => $this->plaintext,
            'prefix' => $this->prefix,
            'last_four' => $this->lastFour,
        ];
    }
}
