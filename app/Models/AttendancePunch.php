<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePunch extends Model
{
    /** Written only by the demo seeder. Machine imports use "import". */
    public const DEMO_SOURCE = 'seed';

    protected $fillable = [
        'employee_id',
        'machine_user_id',
        'punch_datetime',
        'work_date',
        'verify_type',
        'work_code',
        'device_sensor',
        'device_serial',
        'import_batch_id',
        'source',
        'attendance_event_id',
        'direction',
        'is_counted',
    ];

    protected function casts(): array
    {
        return [
            // Company-local clock time, not UTC.
            'punch_datetime' => 'datetime:Y-m-d\TH:i:s',
            // Set only when the shift day is not the punch's own date.
            'work_date' => DateOnly::class,
            'is_counted' => 'boolean',
        ];
    }

    /** Punches that count: not excluded as demonstration data, and not waiting for or refused by HR. */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->where('is_counted', true)->whereNotIn('source', AttendanceSourceRule::excludedSources());
    }

    /** Not from an employee's phone. Imports compare only with these, so a phone punch cannot hide a machine punch. */
    public function scopeNotFromPhone(Builder $query): Builder
    {
        return $query->whereNull('attendance_event_id');
    }

    /** The punches of one shift day, including those made after midnight. */
    public function scopeOnDay(Builder $query, CarbonInterface|string $date): Builder
    {
        $date = Carbon::parse($date)->format('Y-m-d');

        return $query->where(fn (Builder $q) => $q
            ->where('work_date', $date)
            ->orWhere(fn (Builder $own) => $own->whereNull('work_date')->whereDate('punch_datetime', $date)));
    }

    public function isNextDay(): bool
    {
        return $this->work_date !== null && ! $this->work_date->isSameDay($this->punch_datetime);
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'import' => 'Biometric machine',
            AttendanceEvent::GPS => 'Phone (GPS)',
            AttendanceEvent::MANUAL => 'Accepted by HR',
            default => ucfirst($this->source),
        };
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(AttendanceImport::class, 'import_batch_id');
    }
}
