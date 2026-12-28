<?php

namespace App\Notifications;

use App\Support\MailTransport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lets a new employee choose their own password. The link works once and expires. */
class EmployeeInvitation extends Notification
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] private readonly string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('mail.from.name');
        $hours = intdiv((int) config('auth.passwords.invitations.expire'), 60);

        $url = MailTransport::passwordLink([
            'token' => $this->token,
            'email' => $notifiable->email,
            'invitation' => 1,
        ]);

        return (new MailMessage)
            ->subject("You are invited to {$app}")
            ->greeting("Hello {$notifiable->name},")
            ->line("An account has been created for you on {$app}. Choose a password to start using it.")
            ->action('Set your password', $url)
            ->line("This link works once and expires in {$hours} hours. After that, use \"Forgot password\" on the sign-in page.")
            ->line('If you were not expecting this, you can ignore this email.');
    }
}
