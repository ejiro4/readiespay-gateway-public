<?php

declare(strict_types=1);

namespace App\Domain\Fees\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeSchedule extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function rules(): HasMany
    {
        return $this->hasMany(FeeRule::class);
    }
}
