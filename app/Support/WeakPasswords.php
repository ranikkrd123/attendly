<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Passwords that anyone would try first, including ones this app or its setup used before. */
final class WeakPasswords
{
    public const KNOWN = [
        'password', 'password1', 'password12', 'password123', 'password1234', 'password@123', 'Password123', 'Password@123',
        'admin', 'admin123', 'admin@123', 'Admin@123', 'welcome123', 'Welcome@123', 'employee123',
        '12345678', '123456789', '1234567890', 'qwerty123', 'qwerty1234', 'abcd1234',
    ];

    public static function matches(string $password): bool
    {
        return Str::contains($password, ['password', 'qwerty', '12345678'], ignoreCase: true)
            || in_array(Str::lower($password), array_map(Str::lower(...), self::KNOWN), true);
    }
}
