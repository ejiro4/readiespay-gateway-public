<?php

declare(strict_types=1);

namespace App\Domain\Admin\Models;

use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class AdminUser extends AuthUser
{
    use HasApiTokens, Notifiable;

    protected $table = 'admin_users';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'last_login_at' => 'datetime',
        'disabled_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function canReviewKyc(): bool
    {
        return in_array($this->role, ['super_admin', 'compliance'], true);
    }

    public function canApproveLivePromotion(): bool
    {
        return in_array($this->role, ['super_admin', 'compliance'], true);
    }
}
