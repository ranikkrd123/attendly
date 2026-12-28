<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Company-local dates.
 *
 * Dates (attendance_date, holidays, leave dates...) have no time zone. In PHP they
 * are Carbon objects at midnight in the application zone (UTC). today() returns the
 * company's current date in that same form, so it can be compared with them directly.
 */
final class BusinessTime
{
    public static function timezone(): string
    {
        return (string) config('hrms.timezone', 'Asia/Kolkata');
    }

    /** The current moment, shown on the company's clock. */
    public static function now(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    /** The company's current date as a plain date. */
    public static function today(): Carbon
    {
        return Carbon::parse(self::todayString());
    }

    public static function todayString(): string
    {
        return self::now()->format('Y-m-d');
    }

    /** Convert a stored UTC timestamp to the company's clock. */
    public static function local(?CarbonInterface $instant): ?Carbon
    {
        return $instant ? Carbon::instance($instant)->setTimezone(self::timezone()) : null;
    }
}
