<?php

declare(strict_types=1);

namespace App\Domain\Splits\Models;

use App\Domain\Merchants\Models\MerchantSettlementAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SplitEntry extends Model
{
    protected $table = 'merchant_split_entries';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(SplitGroup::class, 'split_group_id');
    }

    public function subaccount(): BelongsTo
    {
        return $this->belongsTo(MerchantSettlementAccount::class, 'subaccount_id');
    }
}
