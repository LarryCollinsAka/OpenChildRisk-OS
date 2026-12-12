<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAlertDemoEnabled
{
    public function handle(Request $request, Closure $next, ?string $country = null): Response
    {
        abort_unless(config('alert-demo.enabled'), 404);

        if ($country !== null) {
            abort_unless(
                $request->query('country', $country) === $country
                    && $request->input('country', $country) === $country,
                404,
            );
        }

        return $next($request);
    }
}
