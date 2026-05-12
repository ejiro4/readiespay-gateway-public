<?php

declare(strict_types=1);

namespace App\Domain\Merchants\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantWebhook extends Model
{
    protected $guarded = [];

    protected $casts = [
        'last_delivered_at' => 'datetime',
        'last_response_status' => 'integer',
    ];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
