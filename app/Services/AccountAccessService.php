<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Ends a user's signed-in sessions and API tokens. */
class AccountAccessService
{
    public function revokeAll(User $user, ?string $exceptSessionId = null): void
    {
        $user->tokens()->delete();

        // Also cancels any "remember me" cookie.
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
                ->delete();
        }
    }

    /** Keeps the stored password but stops it working until a password reset. */
    public function requirePasswordReset(User $user): void
    {
        $user->forceFill(['password_reset_required_at' => now()])->save();
        $this->revokeAll($user);
    }

    /** Any unused reset or invitation link stops working. */
    public function cancelPasswordLinks(User $user): void
    {
        Password::broker('users')->deleteToken($user);
        Password::broker('invitations')->deleteToken($user);
    }

    public function deactivate(User $user): void
    {
        $this->cancelPasswordLinks($user);
        $user->forceFill(['is_active' => false, 'deactivated_at' => now()])->save();
        $this->revokeAll($user);
    }

    public function activate(User $user): void
    {
        $user->forceFill(['is_active' => true, 'deactivated_at' => null])->save();
    }
}
