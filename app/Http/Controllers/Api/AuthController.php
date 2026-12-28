<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\AuditService;
use App\Support\MailTransport;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(
        private readonly AccountAccessService $access,
        private readonly AuditService $audit,
    ) {}

    /**
     * The web app signs in with an HttpOnly session cookie, so no token reaches
     * JavaScript. Other clients get an expiring API token.
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureNotLimited($request);

        $user = User::where('email', $credentials['email'])->first();
        // Hash even when the account does not exist, so response time does not reveal it.
        $valid = Hash::check($credentials['password'], $user?->password ?? $this->dummyHash());

        if (! $user || ! $valid) {
            $this->recordFailure($request);
            $this->audit->log('auth.login_failed', $user, null, ['email' => Str::limit($credentials['email'], 100)]);

            throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
        }

        if (! $user->canSignIn()) {
            $this->audit->log('auth.login_blocked', $user, reason: 'Inactive account', actor: $user);

            throw ValidationException::withMessages(['email' => ['This account is inactive. Contact HR.']]);
        }

        // Only someone who knows the current password reaches this, so it reveals nothing new.
        if ($user->mustResetPassword()) {
            $this->audit->log('auth.login_blocked', $user, reason: 'Password reset required', actor: $user);

            throw ValidationException::withMessages(['email' => ['For security, this account needs a new password. Use "Forgot password" to get a reset link by email.']]);
        }

        RateLimiter::clear($this->throttleKey($request));

        $token = null;

        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        } else {
            $minutes = (int) config('sanctum.expiration');
            $token = $user->createToken('auth-token', ['*'], $minutes ? now()->addMinutes($minutes) : null)->plainTextToken;
        }

        $this->audit->log('auth.login', $user, actor: $user);

        return response()->json([
            'user' => $this->formatUser($user),
            'token' => $token,
        ]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->audit->log('auth.logout', $user, actor: $user);

        // Browsers signed in before this release may send a session and a token.
        if ($bearer = $request->bearerToken()) {
            $token = PersonalAccessToken::findToken($bearer);

            if ($token?->tokenable_id === $user->id) {
                $token->delete();
            }
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        // Otherwise the new empty session is still saved under this user's id.
        Auth::forgetGuards();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', PasswordRule::defaults()],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->forceFill(['password' => Hash::make($validated['password']), 'invited_at' => null])->save();

        // Sign out everywhere else. The browser making the change stays signed in.
        $session = $request->hasSession() ? $request->session() : null;
        $session?->regenerate();
        $this->access->revokeAll($user, $session?->getId());
        $this->access->cancelPasswordLinks($user);
        $this->audit->log('auth.password_changed', $user);

        return response()->json([
            'message' => $session
                ? 'Password updated. Other devices have been signed out.'
                : 'Password updated. Please sign in again.',
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $email = $request->validate(['email' => ['required', 'string', 'email']])['email'];

        // Sent after the reply, and failures only go to the log, so neither timing nor
        // errors reveal which addresses have accounts.
        dispatch(function () use ($email) {
            $user = User::where('email', $email)->first();

            if (! $user?->canSignIn()) {
                return;
            }

            // The "log" mailer would write the working reset link into the log file.
            if (MailTransport::writesToLog()) {
                Log::warning('Password reset email not sent: MAIL_MAILER writes to the log.', ['user_id' => $user->id]);

                return;
            }

            try {
                Password::sendResetLink(['email' => $user->email]);
            } catch (\Throwable $e) {
                Log::error('Password reset email failed.', ['user_id' => $user->id, 'error' => MailTransport::describeError($e)]);
            }
        })->afterResponse();

        return response()->json([
            'message' => 'If that email exists in our system, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'invitation' => ['sometimes', 'boolean'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker($request->boolean('invitation') ? 'invitations' : 'users')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($request) {
                $user->forceFill(['password' => Hash::make($password), 'password_reset_required_at' => null, 'invited_at' => null])->save();
                $this->access->revokeAll($user);
                $this->access->cancelPasswordLinks($user);
                $this->audit->log($request->boolean('invitation') ? 'auth.account_activated' : 'auth.password_reset', $user, actor: $user);

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for every failure, so it does not reveal which emails exist.
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired. Request a new one.'],
            ]);
        }

        return response()->json(['message' => __($status)]);
    }

    private function ensureNotLimited(Request $request): void
    {
        $limits = [
            $this->throttleKey($request) => (int) config('hrms.auth.max_attempts'),
            $this->ipKey($request) => (int) config('hrms.auth.max_attempts_per_ip'),
        ];

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);

                abort(response()->json([
                    'message' => 'Too many failed sign-ins. Try again in '.max(1, (int) ceil($seconds / 60)).' minute(s).',
                ], 429, ['Retry-After' => $seconds]));
            }
        }
    }

    private function recordFailure(Request $request): void
    {
        $decay = (int) config('hrms.auth.decay_seconds');
        RateLimiter::hit($this->throttleKey($request), $decay);
        RateLimiter::hit($this->ipKey($request), $decay);
    }

    private function throttleKey(Request $request): string
    {
        return 'login:'.sha1(Str::lower(trim((string) $request->input('email'))).'|'.$request->ip());
    }

    private function ipKey(Request $request): string
    {
        return 'login-ip:'.sha1((string) $request->ip());
    }

    private function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make(Str::random(20));
    }

    private function formatUser(User $user): array
    {
        $user->loadMissing('employee.department', 'employee.designation', 'employee.shift', 'employee.documents', 'roleModel');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->isAdmin() ? 'admin' : 'employee',
            'role_id' => $user->role_id,
            'assigned_role' => $user->roleModel ? [
                'id' => $user->roleModel->id,
                'name' => $user->roleModel->name,
                'slug' => $user->roleModel->slug,
                'access_level' => $user->roleModel->access_level,
            ] : null,
            'permissions' => $user->permissionKeys(),
            'employee' => $user->employee ? [
                'id' => $user->employee->id,
                'employee_code' => $user->employee->employee_code,
                'first_name' => $user->employee->first_name,
                'last_name' => $user->employee->last_name,
                'department' => $user->employee->department?->name,
                'designation' => $user->employee->designation?->name,
                'shift' => $user->employee->shift?->name,
                'has_profile_photo' => $user->employee->hasProfilePhoto(),
            ] : null,
        ];
    }
}
