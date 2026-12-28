<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    /** The newest classification. Ordinary runs have none. */
    public function classification(): HasOne
    {
        return $this->hasOne(PayrollClassification::class)->latestOfMany();
    }

    public function isDemo(): bool
    {
        return $this->classification?->label === PayrollClassification::DEMO;
    }

    /** Demo and unverified runs stay exactly as they are until marked live. */
    public function isFrozen(): bool
    {
        return in_array($this->classification?->label, [PayrollClassification::DEMO, PayrollClassification::UNVERIFIED], true);
    }

    public function scopeWithoutDemo(Builder $query): Builder
    {
        return $query->whereDoesntHave('classification', fn ($q) => $q->where('label', PayrollClassification::DEMO));
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }
}
