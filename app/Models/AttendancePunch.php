<?php

namespace App\Models;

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
        'verify_type',
        'work_code',
        'device_sensor',
        'device_serial',
        'import_batch_id',
        'source',
    ];

    protected function casts(): array
    {
        return [
            // Company-local clock time, not UTC.
            'punch_datetime' => 'datetime:Y-m-d\TH:i:s',
        ];
    }

    /** Punches that count: every source except those excluded as demonstration data. */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereNotIn('source', AttendanceSourceRule::excludedSources());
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
