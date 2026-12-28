<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\AuditService;
use App\Support\WeakPasswords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Earlier versions gave new logins a default password, so well-known ones may still be in use. */
class DisableDefaultPasswords extends Command
{
    protected $signature = 'hrms:default-passwords {--disable : Replace the password and sign the account out everywhere}';

    protected $description = 'List accounts that still use a default or well-known password, and optionally disable it';

    public function handle(AccountAccessService $access, AuditService $audit): int
    {
        $users = User::with('roleModel')->get()->filter(fn (User $user) => collect(WeakPasswords::KNOWN)->contains(fn (string $weak) => Hash::check($weak, $user->password)));

        if ($users->isEmpty()) {
            $this->info('No account uses a default or well-known password.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Name', 'Role'], $users->map(fn (User $u) => [$u->id, $u->name, $u->roleModel?->name]));

        if (! $this->option('disable')) {
            $this->warn('Nothing was changed. Run again with --disable to replace these passwords. Each person then needs "Forgot password" to sign in, so email must be working.');

            return self::SUCCESS;
        }

        foreach ($users as $user) {
            $user->forceFill(['password' => Hash::make(Str::random(40))])->save();
            $access->revokeAll($user);
            $audit->log('auth.default_password_disabled', $user);
        }

        $this->info("Disabled the weak password on {$users->count()} account(s).");

        return self::SUCCESS;
    }
}
