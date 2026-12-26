<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registration is always open while no user exists (so the first user can become
 * super admin). Once a user exists, the public /register endpoints close unless
 * fortify.registration_enabled is explicitly true.
 * GET /register  -> 404 (page does not exist)   POST /register -> 403
 */
class EnsureRegistrationEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('register') && ! self::registrationOpen()) {
            abort($request->isMethod('GET') || $request->isMethod('HEAD') ? 404 : 403);
        }

        return $next($request);
    }

    public static function registrationOpen(): bool
    {
        if (! User::query()->exists()) {
            return true;
        }

        return (bool) config('fortify.registration_enabled', false);
    }
}