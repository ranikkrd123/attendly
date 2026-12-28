<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    protected $fillable = [
        'month',
        'year',
        'status',
        'generated_by',
        'calculated_at',
        'locked_by',
        'locked_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'year' => 'integer',
            'locked_at' => 'datetime',
            'calculated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        $refuse = function (PayrollRun $run) {
            if ($run->getOriginal('status') === 'locked') {
                throw new \LogicException('A locked payroll cannot be changed.');
            }
        };

        static::updating($refuse);
        static::deleting($refuse);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }
}
