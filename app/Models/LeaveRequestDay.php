<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One day charged by an approved leave request. */
class LeaveRequestDay extends Model
{
    protected $fillable = [
        'leave_request_id',
        'employee_id',
        'leave_date',
        'balance_year',
        'fraction',
        'is_paid',
        'attendance_before',
    ];

    protected function casts(): array
    {
        return [
            'leave_date' => DateOnly::class,
            'balance_year' => 'integer',
            'fraction' => 'decimal:1',
            'is_paid' => 'boolean',
            'attendance_before' => 'array',
        ];
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }
}
