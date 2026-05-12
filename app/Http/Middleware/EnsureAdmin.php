<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Admin\Models\AdminUser;
use App\Exceptions\Api\Forbidden;
use App\Exceptions\Api\Unauthorized;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof AdminUser) {
            throw new Unauthorized('Admin credentials required.');
        }
        if ($user->isDisabled()) {
            throw new Forbidden('This admin account is disabled.');
        }

        return $next($request);
    }
}
