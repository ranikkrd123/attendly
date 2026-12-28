<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\EmployeeInvitation;
use App\Support\MailTransport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class InvitationService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Call after the account is committed. Sending again replaces the earlier link.
     * Returns false if the email could not be sent.
     */
    public function send(User $user): bool
    {
        $user->forceFill(['invited_at' => $user->invited_at ?? now()])->save();

        // The "log" mailer would write the working link into the log file.
        if (MailTransport::writesToLog()) {
            Log::warning('Invitation email not sent: MAIL_MAILER writes to the log.', ['user_id' => $user->id]);

            return false;
        }

        try {
            $user->notify(new EmployeeInvitation(Password::broker('invitations')->createToken($user)));
        } catch (\Throwable $e) {
            Log::error('Invitation email failed.', ['user_id' => $user->id, 'error' => MailTransport::describeError($e)]);

            return false;
        }

        $this->audit->log('auth.invitation_sent', $user);

        return true;
    }

    /** The emailed link stops working. A new invitation can still be sent. */
    public function revoke(User $user): void
    {
        Password::broker('invitations')->deleteToken($user);
        $this->audit->log('auth.invitation_revoked', $user);
    }
}
