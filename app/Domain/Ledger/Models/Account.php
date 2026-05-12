<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Account extends Model
{
    protected $guarded = [];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function balance(): HasOne
    {
        return $this->hasOne(AccountBalance::class, 'account_id');
    }

    public function postings(): HasMany
    {
        return $this->hasMany(Posting::class);
    }
}
