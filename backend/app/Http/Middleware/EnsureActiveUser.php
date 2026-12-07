<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $generation = (int) ($user?->session_generation ?? 0);
        $sessionMatches = $generation === 0 || ($request->hasSession()
            && $request->session()->get('auth.session_generation') === $generation);

        if (! $user || ! $sessionMatches || ! $user->canSignIn()) {
            Auth::guard('web')->logoutCurrentDevice();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['message' => 'No autorizado.'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
