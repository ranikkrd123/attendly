<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
        'is_demo',
    ];

    protected static function booted(): void
    {
        // Days built only from excluded demonstration punches count for nothing.
        static::addGlobalScope('withoutDemo', fn (Builder $query) => $query->where('attendance_daily.is_demo', false));
    }

    /** Include the hidden demonstration days. Needed wherever a day's row may be written. */
    public static function withDemo(): Builder
    {
        return static::withoutGlobalScope('withoutDemo');
    }

    /** @param  iterable<int>  $employeeIds */
    public static function countDemoDays(iterable $employeeIds, CarbonInterface $from, CarbonInterface $to): int
    {
        return static::withDemo()->where('is_demo', true)->whereIn('employee_id', $employeeIds)
            ->whereBetween('attendance_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->count();
    }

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
            'is_demo' => 'boolean',
        ];
    }

    /** Whether check_in or check_out was after midnight, on the day after this shift day. */
    public function isNextDay(string $field): bool
    {
        return $this->{$field} !== null && $this->{$field}->format('Y-m-d') > $this->attendance_date->format('Y-m-d');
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
