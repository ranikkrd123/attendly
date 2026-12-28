<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePunch extends Model
{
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

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(AttendanceImport::class, 'import_batch_id');
    }
}
