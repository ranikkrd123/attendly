<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends Model
{
    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'month',
        'year',
        'days_in_month',
        'payable_days',
        'lop_days',
        'present_days',
        'paid_leave_days',
        'unpaid_leave_days',
        'weekly_off_days',
        'holiday_days',
        'absent_days',
        'not_employed_days',
        'gross_earnings',
        'regular_gross',
        'bonus_total',
        'fixed_deductions',
        'statutory_total',
        'other_deductions',
        'per_day_rate',
        'lop_amount',
        'not_employed_amount',
        'net_pay',
        'earnings',
        'deductions',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'year' => 'integer',
            'days_in_month' => 'integer',
            'payable_days' => 'decimal:1',
            'lop_days' => 'decimal:1',
            'present_days' => 'decimal:1',
            'paid_leave_days' => 'decimal:1',
            'unpaid_leave_days' => 'decimal:1',
            'weekly_off_days' => 'integer',
            'holiday_days' => 'integer',
            'absent_days' => 'decimal:1',
            'not_employed_days' => 'decimal:1',
            'gross_earnings' => 'decimal:2',
            'regular_gross' => 'decimal:2',
            'bonus_total' => 'decimal:2',
            'fixed_deductions' => 'decimal:2',
            'statutory_total' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'per_day_rate' => 'decimal:2',
            'lop_amount' => 'decimal:2',
            'not_employed_amount' => 'decimal:2',
            'net_pay' => 'decimal:2',
            'earnings' => 'array',
            'deductions' => 'array',
        ];
    }

    /** What an employee may see: their own payslips from locked payroll that is not a demonstration. */
    public function scopeVisibleToEmployee(Builder $query, Employee $employee): Builder
    {
        return $query->where('employee_id', $employee->id)
            ->whereHas('payrollRun', fn ($run) => $run->where('status', 'locked')->withoutDemo());
    }

    protected static function booted(): void
    {
        $refuse = function (Payslip $payslip) {
            if (PayrollRun::whereKey($payslip->payroll_run_id)->value('status') === 'locked') {
                throw new \LogicException('Payslips in a locked payroll cannot be changed.');
            }
        };

        static::saving($refuse);
        static::deleting($refuse);
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
