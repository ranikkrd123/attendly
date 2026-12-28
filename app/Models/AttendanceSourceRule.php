<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only. Write through App\Services\DemoAttendanceService. */
class AttendanceSourceRule extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['source', 'is_excluded', 'reason'];

    protected function casts(): array
    {
        return ['is_excluded' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Attendance source rules cannot be changed. Add a new one.'));
        static::deleting(fn () => throw new LogicException('Attendance source rules cannot be deleted.'));
    }

    /** @return list<string> */
    public static function excludedSources(): array
    {
        return static::whereIn('id', static::selectRaw('MAX(id)')->groupBy('source'))
            ->where('is_excluded', true)->pluck('source')->all();
    }
}
