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

    /**
     * A mail error that is safe to log. A server's refusal can quote the message, and
     * with it a working reset or invitation link.
     */
    public static function describeError(\Throwable $e): string
    {
        $text = preg_replace(['~https?://\S+~i', '~[A-Fa-f0-9]{20,}~', '~token\S*~i'], '[removed]', $e->getMessage());

        return class_basename($e).': '.mb_substr((string) $text, 0, 300);
    }

    /** Built from APP_URL, never from the request, whose Host header can be faked. */
    public static function passwordLink(array $values): string
    {
        // After "#", so browsers never send the token to a server and it stays out of access logs.
        return rtrim((string) config('app.url'), '/').'/reset-password#'.http_build_query($values);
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
