<?php

namespace App\Services;

use App\Models\PayrollClassification;
use App\Models\PayrollRun;
use Illuminate\Support\Facades\DB;

class PayrollClassificationService
{
    public function __construct(private readonly AuditService $audit) {}

    /** The run and its payslips are not changed. Returns false when it already has this label. */
    public function classify(PayrollRun $run, string $label, string $reason): bool
    {
        return DB::transaction(function () use ($run, $label, $reason) {
            $run = PayrollRun::lockForUpdate()->findOrFail($run->id);
            $before = $run->classification?->label;

            if ($before === $label) {
                return false;
            }

            PayrollClassification::create(['payroll_run_id' => $run->id, 'label' => $label, 'reason' => $reason]);
            $this->audit->log('payroll.classified', $run, ['classification' => $before], [
                'classification' => $label, 'month' => $run->month, 'year' => $run->year,
            ], $reason);

            return true;
        });
    }
}
