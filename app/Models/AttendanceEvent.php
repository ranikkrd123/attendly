<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One tap on Punch In or Punch Out, as received. Append-only. Write through GpsAttendanceService. */
class AttendanceEvent extends Model
{
    public const UPDATED_AT = null;

    public const IN = 'in';

    public const OUT = 'out';

    public const GPS = 'gps';

    /** No location: the employee asked HR to accept the time instead. */
    public const MANUAL = 'manual';

    /** Why a phone gave no location. */
    public const PROBLEMS = ['denied', 'unavailable', 'timeout', 'unsupported'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_meters' => 'float',
            'recorded_at' => 'datetime',
            'captured_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Attendance events cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Attendance events cannot be deleted.'));
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }
}
