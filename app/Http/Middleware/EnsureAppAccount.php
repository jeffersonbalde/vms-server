<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a phone out as soon as its account may no longer use the app, for
 * example after it is deactivated or given another role.
 */
class EnsureAppAccount
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->canUseApp()) {
            $user->tokens()->delete();

            return response()->json(['message' => 'This account can no longer use the app.'], 401);
        }

        return $next($request);
    }
}
