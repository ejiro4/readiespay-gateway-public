<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Domain\Merchants\Models\MerchantWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MerchantWebhook
 */
final class WebhookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'signing_secret' => $this->signing_secret,
            'last_delivered_at' => $this->last_delivered_at?->toIso8601String(),
            'last_response_status' => $this->last_response_status,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
