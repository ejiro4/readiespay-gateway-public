<?php

declare(strict_types=1);

namespace App\Domain\Rails\Sandbox;

use App\Domain\Ledger\Models\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SandboxChargeState extends Model
{
    protected $table = 'sandbox_charge_state';

    protected $guarded = [];

    protected $casts = [
        'otp_required' => 'boolean',
        'otp_attempts' => 'integer',
        'terminal' => 'boolean',
        'settle_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
