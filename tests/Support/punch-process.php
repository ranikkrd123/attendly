<?php

/*
 * One competing request for GpsConcurrencyTest, in its own process and database connection.
 * Arguments: start time, employee ID, in|out|import, idempotency key. Prints the outcome.
 */

use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Services\AttendanceService;
use App\Services\GpsAttendanceService;
use App\Support\BusinessTime;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! preg_match('/^attendly_test(_\w+)?$/', (string) DB::connection()->getDatabaseName())) {
    exit('Refusing to run outside a test database.');
}

[, $start, $employeeId, $type, $key] = $argv;
$employee = Employee::with('user')->findOrFail($employeeId);
$wait = fn (float $until) => usleep((int) max(0, ($until - microtime(true)) * 1e6));

if ($type === 'import') {
    // An import that began, and first read the day, before the phone punch arrived.
    $wait((float) $start - 1);
    DB::transaction(function () use ($employee, $wait, $start) {
        AttendancePunch::count();
        $wait((float) $start + 1.5);
        $at = BusinessTime::now()->addSeconds(120);
        AttendancePunch::create(['employee_id' => $employee->id, 'machine_user_id' => $employee->employee_code, 'punch_datetime' => $at->format('Y-m-d H:i:s'), 'source' => 'import']);
        app(AttendanceService::class)->rebuildDaily($employee->id, $at->format('Y-m-d'));
    });
    exit('imported');
}

$wait((float) $start);

try {
    $result = app(GpsAttendanceService::class)->punch($employee, $employee->user, $type, [
        'latitude' => 12.97, 'longitude' => 77.59, 'accuracy' => 10,
        'captured_at' => now()->toIso8601String(), 'idempotency_key' => $key,
    ], '127.0.0.1', 'test');
    echo $result['created'] ? 'created' : 'repeated';
} catch (HttpException $e) {
    echo $e->getStatusCode();
} catch (Throwable $e) {
    echo get_class($e).': '.$e->getMessage();
}
