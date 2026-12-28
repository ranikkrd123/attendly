<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    public const EMPLOYMENT_TYPES = ['permanent', 'contract', 'intern', 'temporary'];

    protected $fillable = [
        'user_id',
        'employee_code',
        'first_name',
        'last_name',
        'email',
        'phone',
        'whatsapp_phone',
        'date_of_birth',
        'bank_name',
        'bank_account_no',
        'bank_ifsc',
        'department_id',
        'designation_id',
        'employment_type',
        'manager_id',
        'shift_id',
        'joining_date',
        'exit_date',
        'exit_reason',
        'status',
        'archived_at',
        'archived_by',
        'profile_completed_at',
        'profile_reminder_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => DateOnly::class,
            'exit_date' => DateOnly::class,
            'archived_at' => 'datetime',
            'date_of_birth' => DateOnly::class,
            'profile_completed_at' => 'datetime',
            'profile_reminder_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new \LogicException('Employees are archived, not deleted.');
        });
    }

    /** False before the joining date and after the exit date. A missing date sets no limit. */
    public function isEmployedOn(CarbonInterface $date): bool
    {
        $day = $date->format('Y-m-d');

        return ! ($this->joining_date && $day < $this->joining_date->format('Y-m-d'))
            && ! ($this->exit_date && $day > $this->exit_date->format('Y-m-d'));
    }

    /** Employed for at least one day of the period, including people who have since left. */
    public function scopeEmployedDuring(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query
            ->where(fn ($q) => $q->where('status', 'active')->orWhereNotNull('exit_date'))
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhere('exit_date', '>=', $from->format('Y-m-d')))
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhere('joining_date', '<=', $to->format('Y-m-d')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(Employee::class, 'manager_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function attendancePunches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    public function attendanceDaily(): HasMany
    {
        return $this->hasMany(AttendanceDaily::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function salaryStructures(): HasMany
    {
        return $this->hasMany(SalaryStructure::class);
    }

    public function activeSalaryStructure(): HasOne
    {
        return $this->hasOne(SalaryStructure::class)->where('is_active', true)->latestOfMany('effective_from');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function hasProfilePhoto(): bool
    {
        if ($this->relationLoaded('documents')) {
            return $this->documents->contains(fn (EmployeeDocument $doc) => $doc->category === 'profile_photo');
        }

        return $this->documents()->where('category', 'profile_photo')->exists();
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }

    /** @param  bool  $includePrivate  Phone and joining date, for staff who manage employees. */
    public function toDirectoryArray(bool $includePrivate = false): array
    {
        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'name' => $this->full_name,
            'email' => $this->email,
            'phone' => $includePrivate ? $this->phone : null,
            'department' => $this->department?->name,
            'department_id' => $this->department_id,
            'designation' => $this->designation?->name,
            'designation_id' => $this->designation_id,
            'manager_id' => $this->manager_id,
            'manager_name' => $this->manager?->full_name,
            'joining_date' => $includePrivate ? $this->joining_date?->format('Y-m-d') : null,
            'has_profile_photo' => $this->hasProfilePhoto(),
        ];
    }
}
