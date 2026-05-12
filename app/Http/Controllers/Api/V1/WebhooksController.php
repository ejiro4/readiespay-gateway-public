<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Merchants\Models\MerchantWebhook;
use App\Domain\Webhooks\WebhookDispatcher;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\ValidationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StoreWebhookRequest;
use App\Http\Resources\V1\WebhookResource;
use App\Support\Ulid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class WebhooksController extends Controller
{
    public function __construct(private readonly WebhookDispatcher $dispatcher)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $webhook = MerchantWebhook::query()
            ->where('merchant_id', $user->merchant_id)
            ->first();

        return new JsonResponse([
            'data' => $webhook === null
                ? []
                : [(new WebhookResource($webhook))->toArray($request)],
        ]);
    }

    public function store(StoreWebhookRequest $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $webhook = MerchantWebhook::query()
            ->where('merchant_id', $user->merchant_id)
            ->first();

        $created = false;
        if ($webhook === null) {
            $webhook = MerchantWebhook::create([
                'merchant_id' => $user->merchant_id,
                'url' => $request->validated()['url'],
                'signing_secret' => $this->generateSecret(),
            ]);
            $created = true;
        } else {
            $webhook->forceFill(['url' => $request->validated()['url']])->save();
        }

        return new JsonResponse([
            'data' => (new WebhookResource($webhook->fresh()))->toArray($request),
        ], $created ? 201 : 200);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $webhook = $this->findOwn($user, $id);
        $webhook->delete();

        return new JsonResponse(['status' => 'ok']);
    }

    public function rotateSecret(Request $request, int $id): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $webhook = $this->findOwn($user, $id);
        $webhook->forceFill(['signing_secret' => $this->generateSecret()])->save();

        return new JsonResponse([
            'data' => (new WebhookResource($webhook->fresh()))->toArray($request),
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $this->requireOwner($user);

        $webhook = MerchantWebhook::query()
            ->where('merchant_id', $user->merchant_id)
            ->first();

        if ($webhook === null) {
            throw new ValidationFailed(
                'Configure a webhook URL before sending a test event.',
                [['field' => 'url', 'message' => 'No webhook URL configured.']],
            );
        }

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'reference' => Ulid::generate(),
                'type' => 'payment',
                'status' => 'posted',
                'rail' => 'card',
                'gross' => ['amount_minor' => 500000, 'currency' => 'NGN'],
                'fee' => ['amount_minor' => 7500, 'currency' => 'NGN'],
                'net' => ['amount_minor' => 492500, 'currency' => 'NGN'],
                'customer' => ['email' => 'test-customer@example.com', 'name' => 'Test Customer', 'phone' => null],
                'narration' => 'Sample test event',
                'metadata' => ['test' => true],
                'created_at' => now()->toIso8601String(),
                'posted_at' => now()->toIso8601String(),
            ],
        ];

        $result = $this->dispatcher->deliver(
            url: $webhook->url,
            secret: $webhook->signing_secret,
            payload: $payload,
        );

        $webhook->forceFill([
            'last_delivered_at' => now(),
            'last_response_status' => $result->status,
        ])->save();

        return new JsonResponse([
            'delivery' => $result->toArray(),
            'webhook' => (new WebhookResource($webhook->fresh()))->toArray($request),
        ]);
    }

    private function findOwn(MerchantUser $user, int $id): MerchantWebhook
    {
        $webhook = MerchantWebhook::query()
            ->where('merchant_id', $user->merchant_id)
            ->where('id', $id)
            ->first();

        if ($webhook === null) {
            throw new NotFound('Webhook not found.');
        }

        return $webhook;
    }

    private function requireUser(Request $request): MerchantUser
    {
        $user = $request->user();
        if (! $user instanceof MerchantUser || $user->merchant_id === null) {
            throw new NotFound('Merchant context missing.');
        }

        return $user;
    }

    private function requireOwner(MerchantUser $user): void
    {
        if (! $user->isOwner()) {
            throw new Forbidden('Only owners can manage webhooks.');
        }
    }

    private function generateSecret(): string
    {
        return 'whsec_'.Str::random(48);
    }
}
