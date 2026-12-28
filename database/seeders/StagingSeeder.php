<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\PayrollClassification;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use App\Services\NotificationService;
use App\Services\PayrollClassificationService;
use App\Services\PayrollService;
use App\Support\BusinessTime;
use App\Support\WeakPasswords;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Invented people for testing on real phones. Every name, address and amount is made up.
 * It runs only when APP_ENV is "staging" and the database holds no employees yet.
 */
class StagingSeeder extends Seeder
{
    private const DOMAIN = '@staging.invalid';

    public function run(): void
    {
        $password = (string) env('STAGING_PASSWORD');

        if (! app()->environment('staging') || Employee::exists()) {
            throw new \RuntimeException('Refusing to seed: this needs APP_ENV=staging and a database without employees.');
        }

        if (strlen($password) < 12 || WeakPasswords::matches($password)) {
            throw new \RuntimeException('Set STAGING_PASSWORD to a strong password of 12 or more characters.');
        }

        $this->call(DatabaseSeeder::class);

        $department = Department::create(['name' => 'Test Department']);
        $designation = Designation::create(['name' => 'Test Associate']);
        $base = [
            'department_id' => $department->id, 'designation_id' => $designation->id, 'status' => 'active',
            'shift_id' => Shift::where('code', 'DAY_A')->value('id'), 'joining_date' => '2025-01-01',
        ];

        $manager = $this->person('ST-001', 'Maya', 'manager', $password, $base);
        $asha = $this->person('ST-002', 'Asha', 'employee', $password, $base + ['manager_id' => $manager->id, 'employment_type' => 'permanent']);
        $ravi = $this->person('ST-003', 'Ravi', 'employee', $password, $base + ['manager_id' => $manager->id, 'employment_type' => 'contract']);
        $people = [$manager, $asha, $ravi];
        $this->user('Test HR', 'hr', 'hr', $password);

        // Asha's profile is complete, so she can apply for leave. Ravi's is not.
        $asha->update(['phone' => '9000000002', 'whatsapp_phone' => '9000000002']);
        foreach (config('employee_profile.document_slots') as $category => $label) {
            $this->document($asha, $label, $category, $category === 'profile_photo');
        }
        $this->document($asha, 'Test letter for Asha', 'offer_letter');
        $this->document($ravi, 'Test letter for Ravi', 'offer_letter');

        $this->attendance($people);
        $this->payroll($people);

        foreach ($people as $person) {
            app(LeaveService::class)->ensureBalances($person, (int) BusinessTime::today()->format('Y'));
            app(NotificationService::class)->notify($person->user_id, 'Welcome to the test site', 'Everything here is invented.', '/my-profile');
        }

        Announcement::create([
            'title' => 'This is a test site', 'body' => 'All people and amounts on this site are invented.',
            'priority' => 'normal', 'status' => 'published', 'published_at' => now(),
            'created_by' => User::where('role', 'admin')->value('id'),
        ]);
    }

    private function user(string $name, string $mailbox, string $role, string $password): User
    {
        $role = Role::where('slug', $role)->firstOrFail();

        return User::create([
            'name' => $name, 'email' => $mailbox.self::DOMAIN, 'password' => $password,
            'role' => $role->access_level, 'role_id' => $role->id,
        ]);
    }

    private function person(string $code, string $name, string $role, string $password, array $data): Employee
    {
        $user = $this->user("{$name} Test", strtolower($name), $role, $password);

        return Employee::create([
            'user_id' => $user->id, 'employee_code' => $code, 'first_name' => $name, 'last_name' => 'Test', 'email' => $user->email,
        ] + $data);
    }

    private function document(Employee $employee, string $title, string $category, bool $image = false): void
    {
        $path = "employee-documents/{$employee->employee_code}-{$category}.".($image ? 'png' : 'pdf');
        $content = $image
            ? file_get_contents(public_path('icons/icon-192.png'))
            : Pdf::loadHTML('<h1>'.e($title).'</h1><p>Invented test document.</p>')->output();
        Storage::disk('local')->put($path, $content);

        EmployeeDocument::create([
            'employee_id' => $employee->id, 'title' => $title, 'category' => $category,
            'original_name' => basename($path), 'stored_path' => $path,
            'mime_type' => $image ? 'image/png' : 'application/pdf', 'size' => strlen($content), 'visible_to_employee' => true,
        ]);
    }

    /** Fixed pattern: every 9th day late, every 11th without a second punch, every 13th absent. */
    private function attendance(array $people): void
    {
        $from = BusinessTime::today()->startOfMonth()->subMonthsNoOverflow(3);
        $until = BusinessTime::today()->subDay();

        foreach ($people as $offset => $person) {
            $n = $offset * 4;
            foreach (Carbon::parse($from->format('Y-m-d'))->daysUntil($until->format('Y-m-d')) as $date) {
                $day = $date->format('Y-m-d');
                if (! $date->isWeekend() && ++$n % 13 !== 0) {
                    $times = [$n % 9 === 0 ? '11:10' : '10:25'];
                    if ($n % 11 !== 0) {
                        $times[] = '18:35';
                    }
                    foreach ($times as $time) {
                        AttendancePunch::create([
                            'employee_id' => $person->id, 'machine_user_id' => $person->employee_code,
                            'punch_datetime' => "{$day} {$time}:00", 'source' => 'import',
                        ]);
                    }
                }
                app(AttendanceService::class)->rebuildDaily($person->id, $day);
            }
        }
    }

    /** Oldest month locked and marked demo, the next two locked, the current one a draft. */
    private function payroll(array $people): void
    {
        foreach ($people as $i => $person) {
            $structure = $person->salaryStructures()->create([
                'effective_from' => '2025-01-01', 'is_active' => true, 'pf_applicable' => true,
                'esi_applicable' => false, 'pt_applicable' => true, 'tds_amount' => 0,
            ]);
            $structure->components()->createMany([
                ['category' => 'earning', 'name' => 'Basic', 'amount' => 20000 + 5000 * $i, 'sort_order' => 0],
                ['category' => 'earning', 'name' => 'HRA', 'amount' => 10000, 'sort_order' => 1],
            ]);
        }

        $payroll = app(PayrollService::class);
        foreach ([3, 2, 1, 0] as $ago) {
            $month = BusinessTime::today()->startOfMonth()->subMonthsNoOverflow($ago);
            $run = $payroll->generateRun($month->month, $month->year, null)['run'];
            if ($ago > 0) {
                $payroll->lockRun($run, null);
            }
            if ($ago === 3) {
                app(PayrollClassificationService::class)->classify($run, PayrollClassification::DEMO, 'Checks that employees cannot see it');
            }
        }
    }
}
