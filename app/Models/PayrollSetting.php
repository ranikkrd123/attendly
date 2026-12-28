<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollSetting extends Model
{
    protected $fillable = [
        'pf_enabled', 'pf_rate', 'pf_wage_ceiling',
        'esi_enabled', 'esi_rate', 'esi_gross_ceiling',
        'pt_enabled', 'pt_amount', 'pt_gross_threshold',
    ];

    protected function casts(): array
    {
        return [
            'pf_enabled' => 'boolean',
            'pf_rate' => 'decimal:2',
            'pf_wage_ceiling' => 'decimal:2',
            'esi_enabled' => 'boolean',
            'esi_rate' => 'decimal:2',
            'esi_gross_ceiling' => 'decimal:2',
            'pt_enabled' => 'boolean',
            'pt_amount' => 'decimal:2',
            'pt_gross_threshold' => 'decimal:2',
        ];
    }

    public static function current(): self
    {
        $settings = static::query()->firstOrCreate([]);

        // A new row has only its id in memory. Load the database defaults, or PF and
        // professional tax would be skipped for the first payslip.
        return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;
    }
}
