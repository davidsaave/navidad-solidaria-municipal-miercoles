<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthenticatedUserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function login(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $credentials['email'] = mb_strtolower($credentials['email']);
        $credentials['deleted_at'] = null;

        $authenticated = DB::transaction(function () use ($credentials): bool {
            User::query()->where('email', $credentials['email'])->lockForUpdate()->first();

            return Auth::guard('web')->attempt($credentials, false);
        });

        if (! $authenticated) {
            $activityLogger->record('auth.login_failed');

            throw ValidationException::withMessages([
                'email' => 'Las credenciales proporcionadas no son válidas.',
            ]);
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User || ! $user->canSignIn()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $activityLogger->record('auth.login_denied_inactive', $user instanceof User ? $user : null);

            throw ValidationException::withMessages([
                'email' => 'Las credenciales proporcionadas no son válidas.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put('auth.session_generation', (int) $user->session_generation);
        $activityLogger->record('auth.login_succeeded', $user);

        return response()->json([
            'data' => new AuthenticatedUserResource($user->loadMissing('roles')),
        ]);
    }

    public function logout(Request $request, ActivityLogger $activityLogger): Response
    {
        $user = $request->user();
        $activityLogger->record('auth.logout', $user);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request): AuthenticatedUserResource
    {
        return new AuthenticatedUserResource($request->user()->loadMissing('roles'));
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);

        Password::sendResetLink(['email' => mb_strtolower($request->string('email')->toString()), 'deleted_at' => null]);

        return response()->json([
            'message' => 'Si la cuenta existe, recibirás instrucciones para restablecer la contraseña.',
        ], Response::HTTP_ACCEPTED);
    }

    public function resetPassword(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $credentials = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->numbers()],
        ]);
        $credentials['email'] = mb_strtolower($credentials['email']);
        $credentials['deleted_at'] = null;

        $status = DB::transaction(function () use ($credentials, $activityLogger): string {
            User::query()->where('email', $credentials['email'])->lockForUpdate()->first();

            return Password::reset($credentials, function (User $user, string $password) use ($activityLogger): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                    'session_generation' => (int) $user->session_generation + 1,
                ])->save();

                DB::table('sessions')->where('user_id', $user->getKey())->delete();
                $activityLogger->record('auth.password_reset', $user, $user);
                event(new PasswordReset($user));
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json(['message' => 'La contraseña se restableció correctamente.']);
    }
}
