<?php

declare(strict_types=1);

namespace App\Domain\Merchants\Services;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use App\Domain\Merchants\ValueObjects\SignupResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MerchantSignup
{
    public function __construct(private readonly ApiKeyIssuer $apiKeyIssuer)
    {
    }

    public function signup(string $email, string $password, bool $acceptedTos): SignupResult
    {
        return DB::transaction(function () use ($email, $password, $acceptedTos) {
            $merchant = Merchant::create([
                'type' => 'developer',
                'status' => 'sandbox',
                'kyc_tier_current' => 'tier1',
                'kyc_tier_target' => 'tier1',
            ]);

            $user = MerchantUser::create([
                'merchant_id' => $merchant->id,
                'email' => $email,
                'password' => $password,
                'role' => 'owner',
                'email_verified_at' => Carbon::now(),
                'accepted_tos_at' => $acceptedTos ? Carbon::now() : null,
            ]);

            $publishableKey = $this->apiKeyIssuer->issue($merchant->id, 'sandbox', 'publishable');
            $secretKey = $this->apiKeyIssuer->issue($merchant->id, 'sandbox', 'secret');

            return new SignupResult(
                merchant: $merchant,
                user: $user,
                apiKeys: [$publishableKey, $secretKey],
            );
        });
    }
}
