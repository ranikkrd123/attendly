<?php

return [
    /*
     * The company's business time zone. config('app.timezone') stays UTC so that
     * stored timestamps are UTC; business dates ("today", month ends, payroll
     * periods) are worked out in this zone through App\Support\BusinessTime.
     */
    'timezone' => env('APP_TIMEZONE', 'Asia/Kolkata'),

    'gps' => [
        // Punches beyond these are still recorded and counted, but HR is asked to look at them.
        'review_accuracy_meters' => (float) env('GPS_REVIEW_ACCURACY_METERS', 200),
        'review_clock_seconds' => (int) env('GPS_REVIEW_CLOCK_SECONDS', 300),
        // A session longer than this is a forgotten Punch Out, not a long shift.
        'max_session_hours' => (float) env('GPS_MAX_SESSION_HOURS', 16),
    ],

    'auth' => [
        // Failed logins allowed for one email from one address, and the lock time.
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'decay_seconds' => (int) env('LOGIN_DECAY_SECONDS', 300),
        // Failed logins allowed from one address across all emails.
        'max_attempts_per_ip' => (int) env('LOGIN_MAX_ATTEMPTS_PER_IP', 30),
    ],
];
