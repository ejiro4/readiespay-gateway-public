<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Models;

use App\Domain\Merchants\Models\Merchant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KycSubmission extends Model
{
    protected $table = 'kyc_submissions';

    protected $guarded = [];

    protected $casts = [
        'directors' => 'array',
        'documents' => 'array',
        'risk_flags' => 'array',
        'rejection_reasons' => 'array',
        'bvn_verified_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'submitted_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
