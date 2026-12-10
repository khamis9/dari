<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LoginResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Log in with phone number OR username, plus password.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::findForLogin((string) $request->input(Fortify::username()));

            // Check a password even for an unknown login, so the response time does not tell
            // whether a phone number or username has an account.
            $valid = Hash::check((string) $request->input('password'), $user !== null ? $user->password : self::dummyHash());

            // A deactivated admin cannot log in (same answer as a wrong password).
            return $user && $valid && ! $user->isDeactivated() ? $user : null;
        });
    }

    /**
     * The login as an account key: a phone number in its stored form, a username lowercased.
     */
    public static function throttleLogin(string $login): string
    {
        $login = trim(User::toLatinDigits($login));

        return preg_match('/^[0-9\s+\-().]+$/', $login) === 1
            ? User::normalizePhone($login)
            : Str::transliterate(Str::lower($login));
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('pages::auth.login'));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // 5 tries a minute per account and IP, and 20 a minute per IP across accounts. The account is
        // the normalized login, so "03 123 456", "+961 3 123456" and "03123456" share one counter.
        RateLimiter::for('login', function (Request $request) {
            $login = (string) $request->input(Fortify::username());

            return [
                Limit::perMinute(5)->by('login|'.self::throttleLogin($login).'|'.$request->ip()),
                Limit::perMinute(20)->by('login-ip|'.$request->ip()),
            ];
        });
    }
}
