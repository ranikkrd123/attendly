<?php

namespace App\Providers;

use App\Support\WeakPasswords;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(10)->letters()->numbers()->rules([
            function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && WeakPasswords::matches($value)) {
                    $fail('This password is too easy to guess. Choose another one.');
                }
            },
        ]));

        // The reset page is a React route, so build its address from APP_URL. Never from
        // the request, whose Host header can be faked.
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim((string) config('app.url'), '/')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()]));

        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perHour(10)->by('email:'.sha1(strtolower((string) $request->input('email')))),
        ]);
    }
}
