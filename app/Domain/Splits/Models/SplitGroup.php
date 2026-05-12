<?php

declare(strict_types=1);

namespace App\Domain\Splits\Models;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantSettlementAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SplitGroup extends Model
{
    protected $table = 'merchant_split_groups';

    protected $guarded = [];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(SplitEntry::class, 'split_group_id')->orderBy('sort_order');
    }

    public function bearerSubaccount(): BelongsTo
    {
        return $this->belongsTo(MerchantSettlementAccount::class, 'bearer_subaccount_id');
    }
}
