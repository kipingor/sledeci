<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Central, config-driven authorization for every authenticated web/API route.
 * See config/access.php for the map. Runs after authentication; guests (and
 * public token routes that skip auth) are passed through untouched.
 */
class EnforceModuleAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request); // authentication middleware decides
        }

        $name = $request->route()?->getName();

        // Only named web.* / api.* routes are governed here.
        if (! $name || ! preg_match('/^(?:web|api)\.([^.]+)/', $name, $m)) {
            return $next($request);
        }

        $module = $m[1];

        if ($user->hasRole(config('access.admin_role', ['super-admin', 'admin']))) {
            return $next($request);
        }

        if (in_array($module, config('access.open', []), true)) {
            return $next($request);
        }

        $userRoles = $user->getRoleNames()->all();

        if ($userRoles === []) {
            abort(403, 'Your account has no role assigned. Contact an administrator.');
        }

        $modules = config('access.modules', []);
        $allowed = array_key_exists($module, $modules) ? $modules[$module] : null; // null => any role

        if ($allowed !== null) {
            $matching = array_values(array_intersect($userRoles, $allowed));

            if ($matching === []) {
                abort(403, 'You do not have access to this module.');
            }

            // Read-only roles may not modify data — unless they also hold a writing role.
            $readOnly = config('access.read_only_roles', []);
            $canWrite = array_diff($matching, $readOnly) !== [];

            if (! $canWrite && ! $request->isMethodSafe()) {
                abort(403, 'Your role has read-only access to this module.');
            }
        }

        return $next($request);
    }

    /** Whether the user may change things in a module, not only look. Same rule as handle(). */
    public static function canWrite(User $user, string $module): bool
    {
        return $user->hasRole(config('access.admin_role', ['super-admin', 'admin']))
            || array_diff(array_intersect($user->getRoleNames()->all(), config("access.modules.{$module}", [])), config('access.read_only_roles')) !== [];
    }

    /**
     * Which modules the user may open, for hiding navigation they would be refused.
     * Keys are the config/access.php module names; '*' covers unlisted modules and
     * '@admin' marks admins. Mirrors handle() above for safe (GET) requests.
     *
     * @return array<string, bool>
     */
    public static function navigationAccess(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $isAdmin = $user->hasRole(config('access.admin_role', ['super-admin', 'admin']));
        $userRoles = $user->getRoleNames()->all();
        $hasRole = $userRoles !== [];
        $access = ['*' => $isAdmin || $hasRole, '@admin' => $isAdmin];

        foreach (config('access.modules', []) as $module => $allowed) {
            $access[$module] = $isAdmin
                || ($hasRole && ($allowed === null || array_intersect($userRoles, $allowed) !== []));
        }

        foreach (config('access.open', []) as $module) {
            $access[$module] = true;
        }

        return $access;
    }
}
