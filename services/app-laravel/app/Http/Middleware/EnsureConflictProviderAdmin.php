<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureConflictProviderAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(app()->environment('staging'), 404);

        $user = $request->user('web');
        abort_unless($user?->active && $user->isPlatformUser() && $user->organization_id === null, 403);

        // Providers are global. Both the role and its assignment must be global too.
        $authorized = DB::table('model_has_roles as assignment')
            ->join('roles', 'roles.id', '=', 'assignment.role_id')
            ->where('assignment.model_type', $user->getMorphClass())
            ->where('assignment.model_id', $user->getKey())
            ->whereNull('assignment.organization_id')
            ->whereNull('roles.organization_id')
            ->where('roles.guard_name', 'web')
            ->where('roles.name', 'Platform Super Admin')
            ->exists();

        abort_unless($authorized, 403);

        return $next($request);
    }
}
