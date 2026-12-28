<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDaily extends Model
{
    protected $table = 'attendance_daily';

    protected $fillable = [
        'employee_id',
        'attendance_date',
        'check_in',
        'check_out',
        'punch_count',
        'total_work_minutes',
        'late_minutes',
        'missing_checkout',
        'status',
        'is_corrected',
        'corrected_by',
        'import_batch_id',
        'leave_request_id',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => DateOnly::class,
            // Company-local clock times, as read from the machine. They are not UTC, so
            // they are sent without a zone marker.
            'check_in' => 'datetime:Y-m-d\TH:i:s',
            'check_out' => 'datetime:Y-m-d\TH:i:s',
            'missing_checkout' => 'boolean',
            'is_corrected' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(AttendanceImport::class, 'import_batch_id');
    }
}
