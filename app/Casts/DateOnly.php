<?php

namespace App\Casts;

use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A calendar date, always written as 'Y-m-d'.
 *
 * Laravel's own 'date' cast writes 'Y-m-d 00:00:00'. MariaDB trims that for DATE
 * columns, but SQLite keeps it, so month-end comparisons and date lookups gave
 * different payroll results on the two engines.
 *
 * @implements CastsAttributes<Carbon, mixed>
 */
class DateOnly implements CastsAttributes, SerializesCastableAttributes
{
    /** Return a fresh Carbon each time so changing it cannot alter the model. */
    public bool $withoutObjectCaching = true;

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->format('Y-m-d');
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        // Laravel passes the raw column value here, not the cast one.
        return $value === null || $value === '' ? null : Carbon::parse($value)->startOfDay()->toJSON();
    }
}
