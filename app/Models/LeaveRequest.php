<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveRequest extends Model
{
    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'from_date',
        'to_date',
        'is_half_day',
        'half_day_type',
        'days',
        'exception_requested',
        'reason',
        'status',
        'approved_by',
        'approved_at',
        'admin_remarks',
        'override_reason',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'from_date' => DateOnly::class,
            'to_date' => DateOnly::class,
            'is_half_day' => 'boolean',
            'days' => 'decimal:1',
            'exception_requested' => 'boolean',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function chargedDays(): HasMany
    {
        return $this->hasMany(LeaveRequestDay::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
