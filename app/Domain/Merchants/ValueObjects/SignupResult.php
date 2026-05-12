<?php

declare(strict_types=1);

namespace App\Domain\Merchants\ValueObjects;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;

final readonly class SignupResult
{
    /**
     * @param  IssuedApiKey[]  $apiKeys
     */
    public function __construct(
        public Merchant $merchant,
        public MerchantUser $user,
        public array $apiKeys,
    ) {
    }
}
