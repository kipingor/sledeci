<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\BusinessProfile;

/**
 * Sends admins to the onboarding interview until it has been completed.
 * Other users are not redirected (they cannot complete it); agents stay
 * blocked either way through BusinessProfile::missingFor().
 */
class EnsureOnboardingComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
 
        if (
            ! $user
            || $request->routeIs('onboarding.*')
            || ! $user->hasAnyRole(['super-admin', 'admin'])
            || BusinessProfile::onboarded()
        ) {
            return $next($request);
        }
 
        return redirect()->route('onboarding.show');
    }
}
 