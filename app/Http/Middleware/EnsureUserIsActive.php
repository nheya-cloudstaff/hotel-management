<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a user whose account was deactivated while they were signed in, or rejects their API token.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            // Token (API) requests have no session to end.
            if (! $request->hasSession()) {
                return response()->json(['message' => 'This account has been deactivated.'], 401);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // 303 so a PUT/POST/DELETE from an open tab becomes a GET of the login page.
            return redirect()->route('login', status: 303);
        }

        return $next($request);
    }
}
