<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Rails\Sandbox\SandboxCheckoutService;
use App\Exceptions\Api\LiveModeUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SandboxCheckoutSubmitRequest;
use App\Http\Requests\V1\SandboxOtpSubmitRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SandboxCheckoutController extends Controller
{
    public function __construct(
        private readonly SandboxCheckoutService $checkout,
    ) {
    }

    public function submit(SandboxCheckoutSubmitRequest $request, string $reference): JsonResponse
    {
        $result = $this->checkout->submitCard($reference, (string) $request->input('pan'));

        return new JsonResponse([
            'reference' => $result['transaction']->reference,
            'status' => $this->surfaceStatus($result['outcome']->kind),
            'otp_required' => $result['otp_required'],
            'error_code' => $result['outcome']->errorCode,
            'message' => $result['outcome']->failureReason,
        ]);
    }

    public function submitOtp(SandboxOtpSubmitRequest $request, string $reference): JsonResponse
    {
        $result = $this->checkout->submitOtp($reference, (string) $request->input('otp'));

        return new JsonResponse([
            'reference' => $result['transaction']->reference,
            'status' => $this->surfaceStatus($result['outcome']->kind),
            'error_code' => $result['outcome']->errorCode,
            'message' => $result['outcome']->failureReason,
        ]);
    }

    public function forceSettle(Request $request, string $reference): JsonResponse
    {
        $environment = (string) $request->attributes->get('api_key_environment');
        $merchantId = (int) $request->attributes->get('merchant_id');

        if ($environment !== 'sandbox') {
            throw new LiveModeUnavailable('Live mode is not yet available. The force-settle endpoint is sandbox-only.');
        }

        $tx = $this->checkout->forceSettle($reference, $merchantId);

        return new JsonResponse([
            'reference' => $tx->reference,
            'status' => $tx->status,
            'error_code' => $tx->error_code,
        ]);
    }

    private function surfaceStatus(string $kind): string
    {
        return match ($kind) {
            'success', 'pending_then_success' => 'pending',
            'failed', 'invalid_card' => 'failed',
            'abandoned' => 'pending',
            default => 'pending',
        };
    }
}
