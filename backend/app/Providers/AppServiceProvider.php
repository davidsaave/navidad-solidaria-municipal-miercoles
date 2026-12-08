<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if ($ability === 'portal.access') {
                // El portal es para cuentas sin administración municipal ni punto de entrega.
                return ! $user->isPointDeliverer() && ! $user->holdsPermission('organizations.manage');
            }

            $permissions = $user->operationalPermissions();

            return $permissions === null ? null : in_array($ability, $permissions, true);
        });

        $this->app->make(PermissionRegistrar::class)->registerPermissions(Gate::getFacadeRoot());

        Gate::define('registrations.general.view', fn (User $user): bool => $user->canUseGeneralRegistrations('campaign_registrations.view'));
        Gate::define('registrations.general.create', fn (User $user): bool => $user->canUseGeneralRegistrations('campaign_registrations.create'));

        ResetPassword::createUrlUsing(function ($user, string $token): string {
            return rtrim((string) config('services.frontend.url'), '/').'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
        });

        RateLimiter::for('login', function (Request $request) {
            $key = mb_strtolower((string) $request->input('email')).'|'.$request->ip();

            return [
                Limit::perMinute(5)->by(hash('sha256', $key)),
                Limit::perMinute(30)->by('login-ip:'.hash('sha256', (string) $request->ip())),
            ];
        });

        RateLimiter::for('password-change', function (Request $request) {
            return Limit::perMinute(5)->by('password-change:'.$request->user()?->getKey().'|'.$request->ip());
        });

        RateLimiter::for('password-reset-request', function (Request $request) {
            $key = mb_strtolower((string) $request->input('email')).'|'.$request->ip();

            return [
                Limit::perMinute(3)->by(hash('sha256', $key)),
                Limit::perMinute(20)->by('reset-ip:'.hash('sha256', (string) $request->ip())),
            ];
        });

        RateLimiter::for('password-reset-submit', function (Request $request) {
            return Limit::perMinute(5)->by(hash('sha256', $request->ip().'|'.(string) $request->input('email')));
        });
    }
}
