<?php

namespace App\Console\Commands;

use App\Services\DemoAttendanceService;
use Illuminate\Console\Command;

class DemoAttendance extends Command
{
    protected $signature = 'hrms:demo-attendance {action : exclude or restore} {--reason= : Who decided this, and why}';

    protected $description = 'Leave demonstration punches out of attendance and payroll calculations, or count them again';

    public function handle(DemoAttendanceService $service): int
    {
        $action = $this->argument('action');
        $reason = trim((string) $this->option('reason'));

        if (! in_array($action, ['exclude', 'restore'], true) || $reason === '' || mb_strlen($reason) > 490) {
            $this->error('Use "exclude" or "restore", with a --reason of up to 490 characters.');

            return self::FAILURE;
        }

        $result = $service->setExcluded($action === 'exclude', $reason);
        $this->info($result
            ? "Done: {$result['punches']} demonstration punches on {$result['days']} days. {$result['changed']} daily records updated. No punch was changed or deleted."
            : 'Nothing to change.');

        return self::SUCCESS;
    }
}
