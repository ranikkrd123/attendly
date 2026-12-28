<?php

namespace Database\Seeders;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\SalaryStructure;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Generates demo attendance for a recent window so dashboards and sheets
 * are populated during local QA. Safe to re-run: it clears the window first.
 */
class DemoAttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $attendance = app(AttendanceService::class);

        $start = Carbon::create(2026, 6, 1)->startOfDay();
        $end = Carbon::today();

        $this->seedHolidays();

        $holidays = Holiday::whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->keyBy(fn ($h) => $h->date->format('Y-m-d'));

        $employees = Employee::with('shift')->where('status', 'active')->get();
        $employeeIds = $employees->pluck('id');

        // This seeder deletes attendance in its window, so it must never run over real data.
        $hasRealPunches = AttendancePunch::where('source', '!=', 'seed')
            ->where('punch_datetime', '>=', $start->format('Y-m-d 00:00:00'))->exists();
        $hasLockedPayroll = \App\Models\PayrollRun::where('status', 'locked')->exists();

        if (app()->isProduction() || $hasRealPunches || $hasLockedPayroll) {
            throw new \RuntimeException('Refusing to seed demo attendance: this database holds real attendance or locked payroll.');
        }

        // Clean the demo window so re-runs stay idempotent.
        AttendancePunch::whereIn('employee_id', $employeeIds)
            ->whereBetween('punch_datetime', [$start->format('Y-m-d 00:00:00'), $end->format('Y-m-d 23:59:59')])
            ->delete();
        AttendanceDaily::whereIn('employee_id', $employeeIds)
            ->whereBetween('attendance_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->delete();

        foreach ($employees as $employee) {
            $shift = $employee->shift;

            if (! $shift) {
                continue;
            }

            [$startH, $startM] = array_map('intval', explode(':', substr($shift->start_time, 0, 5)));
            [$endH, $endM] = array_map('intval', explode(':', substr($shift->end_time, 0, 5)));

            $punches = [];
            $now = Carbon::now();

            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $key = $date->format('Y-m-d');

                if ($holidays->has($key)) {
                    continue;
                }

                if ($date->isWeekend() && $shift->weekend_off) {
                    continue;
                }

                // ~8% absent (no punches at all).
                if (random_int(1, 100) <= 8) {
                    continue;
                }

                $shiftStart = $date->copy()->setTime($startH, $startM);

                // Check-in: mostly on time, ~20% late beyond grace.
                $latePush = random_int(1, 100) <= 20 ? random_int(20, 55) : random_int(-8, 12);
                $checkIn = $shiftStart->copy()->addMinutes($latePush);

                // Check-out around shift end (± a bit); ~5% missing checkout.
                $missingCheckout = random_int(1, 100) <= 5;
                $checkOut = $date->copy()->setTime($endH, $endM)->addMinutes(random_int(-15, 40));

                // For today: if the shift has already started, ensure a realistic
                // check-in on/before now; if it hasn't started yet, leave the day pending.
                if ($checkIn->greaterThan($now)) {
                    if ($date->isSameDay($now) && $shiftStart->lessThanOrEqualTo($now)) {
                        $checkIn = $shiftStart->copy()->addMinutes(random_int(0, max(1, $shiftStart->diffInMinutes($now))));
                    } else {
                        continue;
                    }
                }

                $punches[] = $this->punchRow($employee->id, $employee->employee_code, $checkIn);

                if (! $missingCheckout && $checkOut->lessThanOrEqualTo($now)) {
                    $punches[] = $this->punchRow($employee->id, $employee->employee_code, $checkOut);
                }
            }

            if ($punches !== []) {
                AttendancePunch::insert($punches);
            }

            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $attendance->rebuildDaily($employee->id, $date->format('Y-m-d'));
            }
        }

        $this->seedSampleLeave();
        $this->seedSalaryStructures($employees);
        $this->seedBirthdays($employees);

        $this->command?->info('Demo attendance seeded for '.$start->format('Y-m-d').' → '.$end->format('Y-m-d').'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function punchRow(int $employeeId, string $machineUserId, Carbon $at): array
    {
        return [
            'employee_id' => $employeeId,
            'machine_user_id' => $machineUserId,
            'punch_datetime' => $at->format('Y-m-d H:i:s'),
            'verify_type' => 1,
            'source' => 'seed',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function seedHolidays(): void
    {
        $holidays = [
            ['name' => 'Independence Day', 'date' => '2026-08-15'],
            ['name' => 'Gandhi Jayanti', 'date' => '2026-10-02'],
            ['name' => 'Diwali', 'date' => '2026-11-08'],
            ['name' => 'Christmas', 'date' => '2026-12-25'],
        ];

        foreach ($holidays as $h) {
            Holiday::updateOrCreate(
                ['date' => $h['date'], 'name' => $h['name']],
                ['is_optional' => false]
            );
        }
    }

    /**
     * Give each active employee an active salary structure (idempotent) for payroll demos.
     *
     * @param  \Illuminate\Support\Collection<int, Employee>  $employees
     */
    private function seedSalaryStructures($employees): void
    {
        $grossByCode = [
            '20' => 40000, '2' => 30000, '3' => 28000, '4' => 35000,
            '8' => 50000, '9' => 25000, '19' => 22000,
        ];

        foreach ($employees as $employee) {
            if ($employee->salaryStructures()->where('is_active', true)->exists()) {
                continue;
            }

            $gross = $grossByCode[$employee->employee_code] ?? 25000;
            $basic = round($gross * 0.5);

            // PF/ESI/PT are now auto-calculated as statutory deductions, so the
            // structure only carries earnings (+ optional manual TDS).
            $structure = SalaryStructure::create([
                'employee_id' => $employee->id,
                'effective_from' => '2026-01-01',
                'is_active' => true,
                'remarks' => 'Demo structure',
                'pf_applicable' => true,
                'esi_applicable' => true,
                'pt_applicable' => true,
                'tds_amount' => $gross >= 40000 ? 1500 : 0,
            ]);

            $structure->components()->createMany([
                ['category' => 'earning', 'name' => 'Basic', 'amount' => $basic, 'sort_order' => 0],
                ['category' => 'earning', 'name' => 'HRA', 'amount' => round($gross * 0.3), 'sort_order' => 1],
                ['category' => 'earning', 'name' => 'Special Allowance', 'amount' => round($gross * 0.2), 'sort_order' => 2],
            ]);

            // Demo bank details for the bank-advice export.
            if (! $employee->bank_account_no) {
                $employee->update([
                    'bank_name' => 'HDFC Bank',
                    'bank_account_no' => '5010'.str_pad($employee->employee_code, 8, '0', STR_PAD_LEFT),
                    'bank_ifsc' => 'HDFC0001234',
                ]);
            }
        }
    }

    /**
     * Give employees demo birthdays so the "Upcoming Birthdays" feed has data.
     *
     * @param  \Illuminate\Support\Collection<int, Employee>  $employees
     */
    private function seedBirthdays($employees): void
    {
        $today = Carbon::today();
        $offsets = [0, 3, 8, 15, 22, 40, 200]; // days from today; birth years vary

        foreach ($employees->values() as $i => $employee) {
            if ($employee->date_of_birth) {
                continue;
            }

            $offset = $offsets[$i % count($offsets)];
            $age = 25 + ($i * 2);
            $dob = $today->copy()->addDays($offset)->subYears($age);

            $employee->update(['date_of_birth' => $dob->format('Y-m-d')]);
        }
    }

    private function seedSampleLeave(): void
    {
        $leaveService = app(LeaveService::class);
        $employee = Employee::where('status', 'active')->orderBy('id')->first();

        if (! $employee) {
            return;
        }

        // A recent, already-approved 1-day leave so "on leave" widgets have data.
        $leaveDate = Carbon::today()->format('Y-m-d');

        // A pending request from another employee so the approval queue has data.
        $other = Employee::where('status', 'active')->where('id', '!=', $employee->id)->orderBy('id')->first();

        if ($other) {
            $from = Carbon::today()->addDays(5);
            $to = $from->copy()->addDay();

            LeaveRequest::firstOrCreate(
                ['employee_id' => $other->id, 'from_date' => $from->format('Y-m-d'), 'status' => 'pending'],
                [
                    'leave_type_id' => 2,
                    'to_date' => $to->format('Y-m-d'),
                    'is_half_day' => false,
                    'days' => 2,
                    'reason' => 'Demo pending request',
                ]
            );
        }

        $existing = LeaveRequest::where('employee_id', $employee->id)
            ->whereDate('from_date', $leaveDate)
            ->where('status', 'approved')
            ->first();

        if ($existing) {
            // Re-apply only the attendance mark (idempotent); don't touch the balance again.
            AttendanceDaily::updateOrCreate(
                ['employee_id' => $employee->id, 'attendance_date' => $leaveDate],
                [
                    'status' => 'leave',
                    'is_corrected' => true,
                    'remarks' => 'Leave: '.($existing->leaveType->name ?? 'Approved'),
                ]
            );

            return;
        }

        $leave = LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type_id' => 1,
            'from_date' => $leaveDate,
            'to_date' => $leaveDate,
            'is_half_day' => false,
            'days' => 1,
            'reason' => 'Demo approved leave',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $leaveService->applyApproval($leave->load('leaveType'));
    }
}
