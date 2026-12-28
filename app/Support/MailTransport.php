<?php

namespace App\Support;

/** Whether the configured mailer really delivers, and which addresses can be trusted with a reset link. */
final class MailTransport
{
    /** Reserved domains never receive mail. Anyone can read a public inbox. */
    private const UNSAFE_DOMAINS = [
        'example.com', 'example.org', 'example.net', 'localhost',
        'yopmail.com', 'mailinator.com', 'guerrillamail.com', 'tempmail.com', '10minutemail.com',
    ];

    public static function writesToLog(?string $mailer = null): bool
    {
        $config = config('mail.mailers.'.($mailer ?? config('mail.default')), []);

        return ($config['transport'] ?? null) === 'log'
            || collect($config['mailers'] ?? [])->contains(fn (string $name) => self::writesToLog($name));
    }

    public static function delivers(): bool
    {
        return ! self::writesToLog() && config('mail.default') !== 'array';
    }

    public static function isSafeAddress(string $email): bool
    {
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));

        return $domain !== '' && ! in_array($domain, self::UNSAFE_DOMAINS, true)
            && ! preg_match('/(^|\.)(test|invalid|example|localhost)$/', $domain);
    }
}
