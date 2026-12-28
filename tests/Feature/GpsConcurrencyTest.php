<?php

namespace Tests\Feature;

use App\Models\AttendanceDaily;
use App\Models\AttendanceEvent;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Str;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Requests that really arrive at the same moment: separate processes and connections.
 * They must see committed rows, so these tests do not run inside a transaction.
 */
class GpsConcurrencyTest extends TestCase
{
    private const AT_ONCE = 6;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Needs MySQL or MariaDB: an in-memory database cannot be shared by processes.');
        }

        $database = (string) config('database.connections.mysql.database');
        $this->assertMatchesRegularExpression('/^attendly_test(_\w+)?$/', $database);
        $this->artisan('migrate:fresh', ['--seed' => true]);

        $role = Role::where('slug', 'employee')->firstOrFail();
        $user = User::create(['name' => 'Race', 'email' => 'race@example.test', 'password' => 'Correct-Horse-1', 'role' => 'employee', 'role_id' => $role->id]);
        $this->employee = Employee::create(['user_id' => $user->id, 'employee_code' => 'R1', 'first_name' => 'Race', 'last_name' => 'Test', 'email' => $user->email, 'status' => 'active', 'joining_date' => '2025-01-01']);
    }

    protected function tearDown(): void
    {
        // The next test class must build its own database again.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /** @param  list<array{0: string, 1: string}>  $requests type and idempotency key */
    private function atOnce(array $requests): array
    {
        $start = microtime(true) + 4;
        $env = ['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => config('database.connections.mysql.database'), 'DB_PORT' => (string) config('database.connections.mysql.port')];

        $processes = array_map(function (array $request) use ($start, $env) {
            $process = new Process([(new PhpExecutableFinder)->find(), base_path('tests/Support/punch-process.php'), (string) $start, (string) $this->employee->id, ...$request], base_path(), $env);
            $process->start();

            return $process;
        }, $requests);

        $results = array_map(function (Process $process) {
            $process->wait();

            return trim($process->getOutput()) ?: $process->getErrorOutput();
        }, $processes);
        sort($results);

        return $results;
    }

    private function different(string $type): array
    {
        return array_map(fn () => [$type, (string) Str::uuid()], range(1, self::AT_ONCE));
    }

    public function test_simultaneous_punches_create_one_session_and_close_it_once(): void
    {
        $refused = array_fill(0, self::AT_ONCE - 1, '409');

        $this->assertSame([...$refused, 'created'], $this->atOnce($this->different('in')));
        $this->assertSame([1, 1, 1, 1], [AttendanceSession::count(), AttendanceEvent::count(), AttendancePunch::count(), AttendanceDaily::count()]);

        $this->assertSame([...$refused, 'created'], $this->atOnce($this->different('out')));
        $this->assertSame([1, 2, 2, 1], [AttendanceSession::count(), AttendanceEvent::count(), AttendancePunch::count(), AttendanceDaily::count()]);
        $this->assertSame('closed', AttendanceSession::sole()->status);
    }

    public function test_the_same_request_sent_many_times_at_once_is_recorded_once(): void
    {
        $results = $this->atOnce(array_fill(0, self::AT_ONCE, ['in', (string) Str::uuid()]));

        $this->assertSame(['created', ...array_fill(0, self::AT_ONCE - 1, 'repeated')], $results);
        $this->assertSame([1, 1], [AttendanceEvent::count(), AttendancePunch::count()]);
    }

    public function test_a_punch_made_during_an_import_is_not_lost_from_the_day(): void
    {
        if (BusinessTime::now()->format('H:i') >= '23:55') {
            $this->markTestSkipped('Too close to midnight.');
        }

        $this->assertSame(['created', 'imported'], $this->atOnce([['import', '-'], ['in', (string) Str::uuid()]]));

        $day = AttendanceDaily::sole();
        $this->assertSame([2, false], [$day->punch_count, $day->missing_checkout]);
        $this->assertSame(2, AttendancePunch::count());
    }
}
