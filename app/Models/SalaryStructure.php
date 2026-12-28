<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryStructure extends Model
{
    protected $fillable = [
        'employee_id',
        'effective_from',
        'is_active',
        'superseded_at',
        'remarks',
        'pf_applicable',
        'esi_applicable',
        'pt_applicable',
        'tds_amount',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => DateOnly::class,
            'is_active' => 'boolean',
            'superseded_at' => 'datetime',
            'pf_applicable' => 'boolean',
            'esi_applicable' => 'boolean',
            'pt_applicable' => 'boolean',
            'tds_amount' => 'decimal:2',
        ];
    }

    public function basicAmount(): float
    {
        $basic = $this->components
            ->where('category', 'earning')
            ->first(fn ($c) => str_contains(strtolower($c->name), 'basic'));

        return (float) ($basic->amount ?? $this->grossEarnings());
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(SalaryComponent::class);
    }

    public function earnings(): HasMany
    {
        return $this->components()->where('category', 'earning');
    }

    public function deductions(): HasMany
    {
        return $this->components()->where('category', 'deduction');
    }

    public function grossEarnings(): float
    {
        return (float) $this->components->where('category', 'earning')->sum('amount');
    }

    public function totalDeductions(): float
    {
        return (float) $this->components->where('category', 'deduction')->sum('amount');
    }
}
