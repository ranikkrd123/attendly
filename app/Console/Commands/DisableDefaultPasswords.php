<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\AuditService;
use App\Support\MailTransport;
use App\Support\WeakPasswords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Earlier versions gave new logins a default password, so well-known ones may still be in use. */
class DisableDefaultPasswords extends Command
{
    protected $signature = 'hrms:default-passwords
        {--require-reset : Refuse the weak password until the person resets it by email, and sign them out everywhere}
        {--user=* : Only these user IDs}';

    protected $description = 'List accounts that still use a default or well-known password, and optionally require a reset';

    public function handle(AccountAccessService $access, AuditService $audit): int
    {
        $users = User::with('roleModel')
            ->when($this->option('user'), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->get()
            ->filter(fn (User $user) => collect(WeakPasswords::KNOWN)->contains(fn (string $weak) => Hash::check($weak, $user->password)));

        if ($users->isEmpty()) {
            $this->info('No account uses a default or well-known password.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Name', 'Role', 'Can recover by email', 'Reset already required'], $users->map(fn (User $u) => [
            $u->id, $u->name, $u->roleModel?->name,
            MailTransport::isSafeAddress($u->email) ? 'yes' : 'NO: correct the email address first',
            $u->mustResetPassword() ? 'yes' : 'no',
        ]));

        if (! $this->option('require-reset')) {
            $this->warn('Nothing was changed. Run again with --require-reset to apply it.');

            return self::SUCCESS;
        }

        if (! MailTransport::delivers()) {
            $this->error('Nothing was changed. MAIL_MAILER does not send real email, so these people could not get back in.');

            return self::FAILURE;
        }

        $pending = $users->reject(fn (User $u) => $u->mustResetPassword());
        [$ready, $skipped] = $pending->partition(fn (User $u) => MailTransport::isSafeAddress($u->email));

        foreach ($ready as $user) {
            $access->requirePasswordReset($user);
            $audit->log('auth.password_reset_required', $user, reason: 'Default or well-known password');
        }

        $this->info("A password reset is now required on {$ready->count()} account(s).");

        if ($skipped->isNotEmpty()) {
            $this->warn("Skipped {$skipped->count()} account(s) with no usable email address: user ".$skipped->pluck('id')->implode(', ').'.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
