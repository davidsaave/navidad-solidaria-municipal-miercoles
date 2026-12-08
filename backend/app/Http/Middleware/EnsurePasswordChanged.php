<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mientras la cuenta tenga pendiente el cambio de contraseña, solo deja pasar
 * las rutas necesarias para cambiarla, consultar la sesión o cerrarla.
 */
class EnsurePasswordChanged
{
    private const ALLOWED = ['api/me', 'api/logout', 'api/password'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->is(...self::ALLOWED)) {
            return response()->json([
                'message' => 'Debes cambiar tu contraseña antes de continuar.',
                'code' => 'password_change_required',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
