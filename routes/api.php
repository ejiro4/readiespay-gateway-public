<?php

use App\Http\Controllers\Api\V1\Admin\AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\AdminKycSubmissionsController;
use App\Http\Controllers\Api\V1\Admin\AdminOpenApiController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\InitializeChargeController;
use App\Http\Controllers\Api\V1\KeysController;
use App\Http\Controllers\Api\V1\KycDocumentsController;
use App\Http\Controllers\Api\V1\KycSubmissionsController;
use App\Http\Controllers\Api\V1\MerchantProfileController;
use App\Http\Controllers\Api\V1\PublicTransactionController;
use App\Http\Controllers\Api\V1\SandboxCheckoutController;
use App\Http\Controllers\Api\V1\SettlementAccountsController;
use App\Http\Controllers\Api\V1\SplitGroupsController;
use App\Http\Controllers\Api\V1\TeamController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WebhooksController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Customer-facing sandbox checkout (no auth — the customer's browser is hitting these).
    Route::post('/sandbox/checkout/{reference}', [SandboxCheckoutController::class, 'submit'])
        ->where('reference', '[A-Za-z0-9_-]{1,64}');
    Route::post('/sandbox/checkout/{reference}/otp', [SandboxCheckoutController::class, 'submitOtp'])
        ->where('reference', '[A-Za-z0-9_-]{1,64}');

    // Public API requiring an API key only — Sanctum tokens are rejected.
    Route::middleware('public-api-key:api-key-only')->group(function () {
        Route::post('/transactions/initialize', [InitializeChargeController::class, 'store']);
        Route::post('/sandbox/transactions/{reference}/settle', [SandboxCheckoutController::class, 'forceSettle'])
            ->where('reference', '[A-Za-z0-9_-]{1,64}');
    });

    // Public API accepting either an API key or a dashboard Sanctum token.
    Route::middleware('public-api-key')->group(function () {
        Route::get('/transactions/{reference}', [PublicTransactionController::class, 'show'])
            ->where('reference', '[A-Za-z0-9_-]{1,64}');
    });

    Route::post('/auth/signup', [AuthController::class, 'signup']);

    Route::middleware('throttle:auth-attempts')->group(function () {
        Route::post('/auth/login', [AuthController::class, 'login']);
        Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/admin/auth/login', [AdminAuthController::class, 'login']);
    });

    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/transactions', [TransactionController::class, 'index']);

        Route::get('/merchant/profile', [MerchantProfileController::class, 'show']);
        Route::patch('/merchant/profile', [MerchantProfileController::class, 'update']);

        Route::get('/merchant/users', [TeamController::class, 'index']);
        Route::post('/merchant/users', [TeamController::class, 'store']);
        Route::delete('/merchant/users/{id}', [TeamController::class, 'destroy'])
            ->where('id', '[0-9]+');

        Route::get('/merchant/keys/test', [KeysController::class, 'listTest']);
        Route::get('/merchant/keys/live', [KeysController::class, 'listLive']);
        Route::post('/merchant/keys/live/request', [KeysController::class, 'requestLive']);
        Route::post('/merchant/keys/{id}/rotate', [KeysController::class, 'rotate'])
            ->where('id', '[0-9]+');

        Route::get('/merchant/webhooks', [WebhooksController::class, 'index']);
        Route::post('/merchant/webhooks', [WebhooksController::class, 'store']);
        Route::post('/merchant/webhooks/test', [WebhooksController::class, 'test']);
        Route::delete('/merchant/webhooks/{id}', [WebhooksController::class, 'destroy'])
            ->where('id', '[0-9]+');
        Route::post('/merchant/webhooks/{id}/rotate-secret', [WebhooksController::class, 'rotateSecret'])
            ->where('id', '[0-9]+');

        Route::get('/merchant/kyc/submissions', [KycSubmissionsController::class, 'index']);
        Route::post('/merchant/kyc/submissions', [KycSubmissionsController::class, 'store']);
        Route::post('/merchant/kyc/submissions/ltd', [KycSubmissionsController::class, 'storeLtd']);
        Route::post('/merchant/kyc/documents', [KycDocumentsController::class, 'store']);

        Route::get('/merchant/settlement-accounts', [SettlementAccountsController::class, 'index']);
        Route::post('/merchant/settlement-accounts', [SettlementAccountsController::class, 'store']);
        Route::delete('/merchant/settlement-accounts/{id}', [SettlementAccountsController::class, 'destroy'])
            ->where('id', '[0-9]+');

        Route::prefix('admin')->middleware('admin')->group(function () {
            Route::get('/me', [AdminAuthController::class, 'me']);
            Route::post('/logout', [AdminAuthController::class, 'logout']);

            Route::get('/openapi', [AdminOpenApiController::class, 'show']);

            Route::get('/kyc-submissions', [AdminKycSubmissionsController::class, 'index']);
            Route::get('/kyc-submissions/{id}', [AdminKycSubmissionsController::class, 'show'])
                ->where('id', '[0-9]+');
            Route::post('/kyc-submissions/{id}/approve', [AdminKycSubmissionsController::class, 'approve'])
                ->where('id', '[0-9]+');
            Route::post('/kyc-submissions/{id}/reject', [AdminKycSubmissionsController::class, 'reject'])
                ->where('id', '[0-9]+');
            Route::post('/kyc-submissions/{id}/revoke-approval', [AdminKycSubmissionsController::class, 'revokeApproval'])
                ->where('id', '[0-9]+');
            Route::get('/kyc-submissions/{id}/documents/{kind}', [AdminKycSubmissionsController::class, 'documentStream'])
                ->where('id', '[0-9]+')
                ->where('kind', '[a-z_]+');
        });

        Route::get('/merchant/split-groups', [SplitGroupsController::class, 'index']);
        Route::post('/merchant/split-groups', [SplitGroupsController::class, 'store']);
        Route::patch('/merchant/split-groups/{id}', [SplitGroupsController::class, 'update'])
            ->where('id', '[0-9]+');
        Route::delete('/merchant/split-groups/{id}', [SplitGroupsController::class, 'destroy'])
            ->where('id', '[0-9]+');
        Route::post('/merchant/split-groups/{id}/preview', [SplitGroupsController::class, 'preview'])
            ->where('id', '[0-9]+');
    });
});
