<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Exports\AttendanceSheetExport;
use App\Http\Controllers\Controller;
use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\Holiday;
use App\Services\AttendanceService;
use App\Services\AuditService;
use App\Services\DayStatusService;
use App\Services\PeriodLockService;
use App\Services\TeamScopeService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceSheetController extends Controller
{
    public function __construct(
        private readonly DayStatusService $dayStatus,
        private readonly AttendanceService $attendance,
        private readonly PeriodLockService $periods,
        private readonly TeamScopeService $team,
        private readonly AuditService $audit,
    ) {}

    public function sheet(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'employee_id' => ['nullable', 'exists:employees,id'],
        ]);

        $employees = $this->visibleEmployees($request, (int) $validated['month'], (int) $validated['year'])
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->department_id))
            ->when($request->filled('employee_id'), fn ($q) => $q->where('id', $request->employee_id))
            ->orderBy('employee_code')
            ->get();

        return response()->json($this->buildGrid($employees, (int) $validated['month'], (int) $validated['year']));
    }

    public function myAttendance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $employee = Employee::with(['department:id,name', 'shift'])
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        $grid = $this->buildGrid(collect([$employee]), (int) $validated['month'], (int) $validated['year']);
        $grid['employee'] = $grid['employees'][0] ?? null;
        unset($grid['employees']);

        return response()->json($grid);
    }

    /** One of the employee's own days, with the punches recorded for it. */
    public function myDay(Request $request, string $date): JsonResponse
    {
        abort_unless(Carbon::canBeCreatedFromFormat($date, 'Y-m-d'), 404);

        $employee = Employee::where('user_id', $request->user()->id)->first();

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        return response()->json(['data' => [
            'date' => $date,
            'punches' => AttendancePunch::where('employee_id', $employee->id)
                ->onDay($date)
                ->counted()
                ->orderBy('punch_datetime')
                ->get()
                ->map(fn (AttendancePunch $punch) => [
                    'time' => $punch->punch_datetime->format('H:i'),
                    'next_day' => $punch->isNextDay(),
                    'source' => $punch->sourceLabel(),
                    'direction' => $punch->direction,
                ]),
            'sessions' => AttendanceSession::where('employee_id', $employee->id)
                ->where('work_date', $date)->orderBy('id')->get()->map->summary(),
        ]]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
        ]);

        $employees = $this->visibleEmployees($request, (int) $validated['month'], (int) $validated['year'])
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->department_id))
            ->orderBy('employee_code')
            ->get();

        $grid = $this->buildGrid($employees, (int) $validated['month'], (int) $validated['year']);
        $filename = "attendance-{$validated['year']}-".str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT).'.xlsx';

        return Excel::download(new AttendanceSheetExport($grid), $filename);
    }

    public function dailyDetail(Request $request, AttendanceDaily $daily): JsonResponse
    {
        $this->team->assertCanSee($request->user(), $daily->employee_id);

        $daily->load('employee:id,employee_code,first_name,last_name');

        $punches = AttendancePunch::where('employee_id', $daily->employee_id)
            ->onDay($daily->attendance_date)
            ->counted()
            ->orderBy('punch_datetime')
            ->get(['id', 'punch_datetime', 'verify_type', 'device_serial', 'source', 'direction'])
            ->each(fn (AttendancePunch $punch) => $punch->setAttribute('source_label', $punch->sourceLabel()));

        return response()->json([
            'data' => $daily,
            'punches' => $punches,
        ]);
    }

    public function updateDaily(Request $request, AttendanceDaily $daily): JsonResponse
    {
        $validated = $request->validate([
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            // The time was after midnight, on the day after the shift day.
            'check_in_next_day' => ['nullable', 'boolean'],
            'check_out_next_day' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(['present', 'absent', 'leave', 'half_day', 'holiday', 'wfh', 'weekly_off'])],
            // Kept in the audit log with the old and new values.
            'remarks' => ['required', 'string', 'min:3', 'max:500'],
        ], ['remarks.required' => 'Give the reason for this correction.'], ['remarks' => 'reason']);

        $date = $daily->attendance_date->format('Y-m-d');
        $at = fn (string $field) => isset($validated[$field])
            ? Carbon::parse("{$date} {$validated[$field]}")->addDays($request->boolean("{$field}_next_day") ? 1 : 0)
            : null;
        [$checkIn, $checkOut] = [$at('check_in'), $at('check_out')];

        foreach (['check_in' => $checkIn, 'check_out' => $checkOut] as $field => $time) {
            if ($time && $request->boolean("{$field}_next_day") && $time->format('Y-m-d H:i') > BusinessTime::now()->format('Y-m-d H:i')) {
                throw ValidationException::withMessages([$field => ['This time on the next day has not happened yet.']]);
            }
        }

        if ($checkIn && $checkOut && $checkOut->lte($checkIn)) {
            throw ValidationException::withMessages(['check_out' => ['Check-out must be after check-in. If the shift ended after midnight, choose "next day".']]);
        }

        if ($checkIn && $checkOut && $checkIn->diffInMinutes($checkOut) >= 1440) {
            throw ValidationException::withMessages(['check_out' => ['Check-out is 24 hours or more after check-in. Check the "next day" choice.']]);
        }

        DB::transaction(function () use ($daily, $date, $checkIn, $checkOut, $validated, $request) {
            $this->periods->assertOpen([$date]);

            $daily = AttendanceDaily::lockForUpdate()->findOrFail($daily->id);
            $before = $daily->attributesToArray();

            $daily->update([
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'total_work_minutes' => ($checkIn && $checkOut) ? (int) $checkIn->diffInMinutes($checkOut) : null,
                'late_minutes' => $checkIn ? $this->attendance->calculateLateMinutes($daily->employee_id, $checkIn, $date) : 0,
                'missing_checkout' => $checkIn && ! $checkOut,
                'status' => $validated['status'],
                'remarks' => $validated['remarks'],
                'is_corrected' => true,
                'corrected_by' => $request->user()->id,
            ]);

            $this->audit->logChanges('attendance.corrected', $daily, $before, $validated['remarks']);
        });

        return response()->json([
            'message' => 'Attendance updated successfully.',
            'data' => $daily->fresh(),
        ]);
    }

    /**
     * Create or fetch a daily record for manual correction on days with no punches.
     */
    public function ensureDaily(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'date' => ['required', 'date'],
        ]);

        $date = Carbon::parse($validated['date'])->startOfDay();
        abort_if($date->gt(BusinessTime::today()), 422, 'Attendance cannot be corrected for a future date.');

        $daily = DB::transaction(function () use ($validated, $date) {
            $this->periods->assertOpen([$date]);

            // Start from what the day already counts as. Opening a weekly off or holiday
            // used to store it as absent, which cost the employee a day's pay.
            $employee = Employee::with('shift')->findOrFail($validated['employee_id']);
            $status = $this->dayStatus->resolve(null, $date, $employee, Holiday::where('date', $date->format('Y-m-d'))->exists());
            abort_if($status === 'not_employed', 422, 'The employee was not employed on this date.');

            return $this->attendance->openDaily(
                $employee->id,
                $date->format('Y-m-d'),
                in_array($status, ['holiday', 'weekly_off'], true) ? $status : 'absent',
            );
        });

        return $this->dailyDetail($request, $daily);
    }

    private function visibleEmployees(Request $request, int $month, int $year)
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $ids = $this->team->employeeIds($request->user());

        return Employee::query()
            ->with(['department:id,name', 'shift'])
            ->employedDuring($start, $start->copy()->endOfMonth())
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Employee>  $employees
     * @return array<string, mixed>
     */
    private function buildGrid($employees, int $month, int $year): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;

        $employeeIds = $employees->pluck('id');

        $dailyRecords = AttendanceDaily::whereIn('employee_id', $employeeIds)
            ->where('attendance_date', '>=', $start->format('Y-m-d'))
            ->where('attendance_date', '<=', $end->format('Y-m-d'))
            ->get()
            ->groupBy(fn ($r) => $r->employee_id.'_'.$r->attendance_date->format('Y-m-d'));

        $holidays = Holiday::where('date', '>=', $start->format('Y-m-d'))
            ->where('date', '<=', $end->format('Y-m-d'))
            ->get()
            ->keyBy(fn ($h) => $h->date->format('Y-m-d'));

        $rows = $employees->map(function (Employee $employee) use (
            $daysInMonth, $year, $month, $dailyRecords, $holidays
        ) {
            $days = [];
            $summary = ['present' => 0, 'absent' => 0, 'leave' => 0, 'half_day' => 0, 'holiday' => 0, 'weekly_off' => 0, 'wfh' => 0, 'late' => 0];

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $date = Carbon::create($year, $month, $d);
                $key = $employee->id.'_'.$date->format('Y-m-d');
                $daily = $dailyRecords->get($key)?->first();

                $holiday = $holidays->get($date->format('Y-m-d'));
                $status = $this->dayStatus->resolve($daily?->status, $date, $employee, $holiday !== null);
                $days[$d] = ['status' => $status];

                if ($status === 'holiday' && ! $daily) {
                    $days[$d]['holiday_name'] = $holiday->name;
                }

                if ($daily && $status !== 'not_employed') {
                    $days[$d] = [
                        'daily_id' => $daily->id,
                        'status' => $status,
                        'check_in' => $daily->check_in?->format('H:i'),
                        'check_out' => $daily->check_out?->format('H:i'),
                        'check_in_next_day' => $daily->isNextDay('check_in'),
                        'check_out_next_day' => $daily->isNextDay('check_out'),
                        'work_minutes' => $daily->total_work_minutes,
                        'late_minutes' => $daily->late_minutes,
                        'missing_checkout' => $daily->missing_checkout,
                        'is_corrected' => $daily->is_corrected,
                    ];
                    if ($daily->late_minutes > 0) {
                        $summary['late']++;
                    }
                }

                if ($status && isset($summary[$status])) {
                    $summary[$status]++;
                }
            }

            return [
                'employee_id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => trim($employee->first_name.' '.($employee->last_name ?? '')),
                'department' => $employee->department?->name,
                'shift' => $employee->shift?->name,
                'days' => $days,
                'summary' => $summary,
            ];
        });

        return [
            'month' => $month,
            'year' => $year,
            'days_in_month' => $daysInMonth,
            'is_locked' => $this->periods->isLocked($month, $year),
            'demo_days_excluded' => AttendanceDaily::countDemoDays($employeeIds, $start, $end),
            'employees' => $rows->values(),
        ];
    }
}
