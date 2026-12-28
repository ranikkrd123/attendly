<?php

namespace App\Console\Commands;

use App\Models\PayrollClassification;
use App\Models\PayrollRun;
use App\Services\PayrollClassificationService;
use Illuminate\Console\Command;

class ClassifyPayroll extends Command
{
    protected $signature = 'hrms:classify-payroll {year} {month} {label : demo, unverified or live} {--reason= : Who decided this, and why}';

    protected $description = 'Mark a payroll run as demo, unverified or live without changing the run or its payslips';

    public function handle(PayrollClassificationService $service): int
    {
        $label = (string) $this->argument('label');
        $reason = trim((string) $this->option('reason'));

        if (! in_array($label, PayrollClassification::LABELS, true) || $reason === '' || mb_strlen($reason) > 490) {
            $this->error('Give a label (demo, unverified or live) and a --reason of up to 490 characters.');

            return self::FAILURE;
        }

        $run = PayrollRun::where('year', $this->argument('year'))->where('month', $this->argument('month'))->first();

        if (! $run) {
            $this->error('There is no payroll run for that month.');

            return self::FAILURE;
        }

        $this->info($service->classify($run, $label, $reason)
            ? "Payroll {$run->year}-{$run->month} is now marked {$label}. The run and its payslips were not changed."
            : "Payroll {$run->year}-{$run->month} is already marked {$label}.");

        return self::SUCCESS;
    }
}
