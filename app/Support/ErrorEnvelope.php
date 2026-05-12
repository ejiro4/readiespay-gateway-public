<?php

declare(strict_types=1);

namespace App\Support;

final class ErrorEnvelope
{
    /**
     * @param  array<string, mixed>|list<mixed>  $details
     * @return array{status: string, code: string, message: string, request_id: string, details: array<string, mixed>|list<mixed>}
     */
    public static function build(string $code, string $message, string $requestId, array $details = []): array
    {
        return [
            'status' => 'error',
            'code' => $code,
            'message' => $message,
            'request_id' => $requestId,
            'details' => $details,
        ];
    }
}
