<?php

namespace App\Http\Controllers\Api;

use App\Exports\AttendanceSheetExport;
use App\Http\Controllers\Controller;
use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceSheetController extends Controller
{
    public function sheet(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'employee_id' => ['nullable', 'exists:employees,id'],
        ]);

        $employees = Employee::query()
            ->with(['department:id,name', 'shift'])
            ->where('status', 'active')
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

    public function export(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
        ]);

        $employees = Employee::query()
            ->with(['department:id,name', 'shift'])
            ->where('status', 'active')
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->department_id))
            ->orderBy('employee_code')
            ->get();

        $grid = $this->buildGrid($employees, (int) $validated['month'], (int) $validated['year']);
        $filename = "attendance-{$validated['year']}-".str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT).'.xlsx';

        return Excel::download(new AttendanceSheetExport($grid), $filename);
    }

    public function dailyDetail(AttendanceDaily $daily): JsonResponse
    {
        $daily->load('employee:id,employee_code,first_name,last_name');

        $punches = AttendancePunch::where('employee_id', $daily->employee_id)
            ->whereDate('punch_datetime', $daily->attendance_date)
            ->orderBy('punch_datetime')
            ->get(['id', 'punch_datetime', 'verify_type', 'device_serial']);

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
            'status' => ['required', Rule::in(['present', 'absent', 'leave', 'half_day', 'holiday', 'wfh', 'weekly_off'])],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $date = $daily->attendance_date->format('Y-m-d');
        $checkIn = $validated['check_in'] ? Carbon::parse("{$date} {$validated['check_in']}") : null;
        $checkOut = $validated['check_out'] ? Carbon::parse("{$date} {$validated['check_out']}") : null;

        $workMinutes = ($checkIn && $checkOut) ? $checkIn->diffInMinutes($checkOut) : null;

        $daily->update([
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'total_work_minutes' => $workMinutes,
            'missing_checkout' => $checkIn && ! $checkOut,
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? null,
            'is_corrected' => true,
            'corrected_by' => $request->user()->id,
        ]);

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

        $daily = AttendanceDaily::firstOrCreate(
            [
                'employee_id' => $validated['employee_id'],
                'attendance_date' => $validated['date'],
            ],
            ['status' => 'absent', 'punch_count' => 0]
        );

        return $this->dailyDetail($daily);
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
        $today = Carbon::today();

        $employeeIds = $employees->pluck('id');

        $dailyRecords = AttendanceDaily::whereIn('employee_id', $employeeIds)
            ->whereBetween('attendance_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->groupBy(fn ($r) => $r->employee_id.'_'.$r->attendance_date->format('Y-m-d'));

        $holidays = Holiday::whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->keyBy(fn ($h) => $h->date->format('Y-m-d'));

        $rows = $employees->map(function (Employee $employee) use (
            $daysInMonth, $year, $month, $dailyRecords, $holidays, $today
        ) {
            $days = [];
            $summary = ['present' => 0, 'absent' => 0, 'leave' => 0, 'half_day' => 0, 'holiday' => 0, 'weekly_off' => 0, 'wfh' => 0, 'late' => 0];

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $date = Carbon::create($year, $month, $d);
                $key = $employee->id.'_'.$date->format('Y-m-d');
                $daily = $dailyRecords->get($key)?->first();

                if ($daily) {
                    $status = $daily->status;
                    $days[$d] = [
                        'daily_id' => $daily->id,
                        'status' => $status,
                        'check_in' => $daily->check_in?->format('H:i'),
                        'check_out' => $daily->check_out?->format('H:i'),
                        'late_minutes' => $daily->late_minutes,
                        'missing_checkout' => $daily->missing_checkout,
                        'is_corrected' => $daily->is_corrected,
                    ];
                    if ($daily->late_minutes > 0) {
                        $summary['late']++;
                    }
                } elseif ($holidays->has($date->format('Y-m-d'))) {
                    $status = 'holiday';
                    $days[$d] = ['status' => 'holiday', 'holiday_name' => $holidays->get($date->format('Y-m-d'))->name];
                } elseif ($date->isWeekend() && $employee->shift?->weekend_off) {
                    $status = 'weekly_off';
                    $days[$d] = ['status' => 'weekly_off'];
                } elseif ($date->lt($today)) {
                    $status = 'absent';
                    $days[$d] = ['status' => 'absent'];
                } elseif ($date->isSameDay($today)) {
                    // Today with no punch yet is pending, not absent.
                    $status = 'pending';
                    $days[$d] = ['status' => 'pending'];
                } else {
                    $status = null;
                    $days[$d] = ['status' => null];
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
            'employees' => $rows->values(),
        ];
    }
}
