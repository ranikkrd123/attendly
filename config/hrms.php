<?php

return [
    /*
     * The company's business time zone. config('app.timezone') stays UTC so that
     * stored timestamps are UTC; business dates ("today", month ends, payroll
     * periods) are worked out in this zone through App\Support\BusinessTime.
     */
    'timezone' => env('APP_TIMEZONE', 'Asia/Kolkata'),

    'auth' => [
        // Failed logins allowed for one email from one address, and the lock time.
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'decay_seconds' => (int) env('LOGIN_DECAY_SECONDS', 300),
        // Failed logins allowed from one address across all emails.
        'max_attempts_per_ip' => (int) env('LOGIN_MAX_ATTEMPTS_PER_IP', 30),
    ],
];
