<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

final class DeliveryResult
{
    public function __construct(
        public readonly ?int $status,
        public readonly int $latencyMs,
        public readonly string $eventId,
        public readonly ?string $bodyExcerpt,
        public readonly ?string $error,
    ) {
    }

    public function succeeded(): bool
    {
        return $this->status !== null && $this->status >= 200 && $this->status < 300;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'latency_ms' => $this->latencyMs,
            'event_id' => $this->eventId,
            'body_excerpt' => $this->bodyExcerpt,
            'error' => $this->error,
            'succeeded' => $this->succeeded(),
        ];
    }
}
