<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Exceptions\Api\ApiException;
use App\Support\ErrorEnvelope;
use App\Support\Ulid;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class Handler
{
    public static function renderApiException(ApiException $e, Request $request): JsonResponse
    {
        return self::respond(
            status: $e->httpStatus(),
            code: $e->errorCode(),
            message: $e->getMessage(),
            requestId: self::requestIdFrom($request),
            details: $e->details(),
        );
    }

    public static function renderValidationException(ValidationException $e, Request $request): JsonResponse
    {
        $details = [];
        foreach ($e->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $details[] = ['field' => $field, 'message' => $message];
            }
        }

        return self::respond(
            status: 422,
            code: 'VALIDATION_FAILED',
            message: 'The given data was invalid.',
            requestId: self::requestIdFrom($request),
            details: $details,
        );
    }

    public static function renderAuthenticationException(AuthenticationException $e, Request $request): JsonResponse
    {
        return self::respond(
            status: 401,
            code: 'UNAUTHENTICATED',
            message: 'Your session has expired. Please log in again.',
            requestId: self::requestIdFrom($request),
        );
    }

    public static function renderThrottleException(ThrottleRequestsException $e, Request $request): JsonResponse
    {
        $response = self::respond(
            status: 429,
            code: 'TOO_MANY_REQUESTS',
            message: 'Too many attempts. Please wait and try again.',
            requestId: self::requestIdFrom($request),
        );

        $retryAfter = $e->getHeaders()['Retry-After'] ?? null;
        if ($retryAfter !== null) {
            $response->headers->set('Retry-After', (string) $retryAfter);
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $details
     */
    private static function respond(int $status, string $code, string $message, string $requestId, array $details = []): JsonResponse
    {
        $envelope = ErrorEnvelope::build(
            code: $code,
            message: $message,
            requestId: $requestId,
            details: $details,
        );

        return new JsonResponse($envelope, $status);
    }

    private static function requestIdFrom(Request $request): string
    {
        return $request->header('X-Request-Id')
            ?? $request->attributes->get('request_id')
            ?? Ulid::generate('req');
    }
}
