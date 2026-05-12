<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    protected $guarded = [];

    protected $casts = [
        'settings_snapshot' => 'array',
        'metadata' => 'array',
        'posted_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    public function postings(): HasMany
    {
        return $this->hasMany(Posting::class)->orderBy('sequence');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by');
    }
}
