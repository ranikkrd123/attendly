<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Exports\GenericReportExport;
use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\SavedReport;
use App\Services\ReportService;
use App\Services\TeamScopeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly TeamScopeService $team,
    ) {}

    public function attendance(Request $request): JsonResponse
    {
        $v = $this->validateMonth($request);

        return response()->json(
            $this->reports->attendanceReport($v['month'], $v['year'], $request->integer('department_id') ?: null, $this->team->employeeIds($request->user()))
        );
    }

    public function leave(Request $request): JsonResponse
    {
        $v = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
        ]);

        return response()->json(
            $this->reports->leaveReport((int) $v['year'], $request->integer('department_id') ?: null, $this->team->employeeIds($request->user()))
        );
    }

    public function payroll(Request $request): JsonResponse
    {
        $v = $this->validateMonth($request);

        return response()->json($this->reports->payrollReport($v['month'], $v['year']));
    }

    public function exportAttendance(Request $request): BinaryFileResponse
    {
        $v = $this->validateMonth($request);
        $report = $this->reports->attendanceReport($v['month'], $v['year'], $request->integer('department_id') ?: null, $this->team->employeeIds($request->user()));

        $headings = ['Code', 'Name', 'Department', 'Present', 'Absent', 'Leave', 'Half Day', 'Weekly Off', 'Holiday', 'Late Days'];
        $rows = array_map(fn ($r) => [
            $r['employee_code'], $r['name'], $r['department'] ?? '',
            $r['present'], $r['absent'], $r['leave'], $r['half_day'], $r['weekly_off'], $r['holiday'], $r['late'],
        ], $report['per_employee']);

        return $this->downloadExcel($headings, $rows, 'Attendance', "attendance-report-{$v['year']}-".$this->pad($v['month']));
    }

    public function exportLeave(Request $request): BinaryFileResponse
    {
        $v = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
        ]);
        $report = $this->reports->leaveReport((int) $v['year'], $request->integer('department_id') ?: null, $this->team->employeeIds($request->user()));

        $headings = ['Code', 'Employee', 'Approved Days', 'Requests'];
        $rows = array_map(fn ($r) => [$r['employee_code'], $r['name'], $r['days'], $r['requests']], $report['by_employee']);

        return $this->downloadExcel($headings, $rows, 'Leave', "leave-report-{$v['year']}");
    }

    public function exportPayroll(Request $request): BinaryFileResponse
    {
        $v = $this->validateMonth($request);
        $report = $this->reports->payrollReport($v['month'], $v['year']);
        abort_if($report['is_demo'] ?? false, 404, 'This month holds demonstration payroll, which is not reported.');

        $headings = ['Code', 'Name', 'Department', 'Gross', 'LOP', 'Not Employed', 'Deductions', 'Net Pay'];
        $rows = array_map(fn ($r) => [
            $r['employee_code'], $r['name'], $r['department'],
            $r['gross'], $r['lop'], $r['not_employed'], $r['deductions'], $r['net'],
        ], $report['per_employee']);

        return $this->downloadExcel($headings, $rows, 'Payroll', "payroll-report-{$v['year']}-".$this->pad($v['month']));
    }

    public function pdfAttendance(Request $request): Response
    {
        $v = $this->validateMonth($request);
        $deptId = $request->integer('department_id') ?: null;
        $report = $this->reports->attendanceReport($v['month'], $v['year'], $deptId, $this->team->employeeIds($request->user()));

        $pdf = Pdf::loadView('reports.attendance', [
            'company' => CompanySetting::current()->displayName(),
            'periodLabel' => Carbon::create($v['year'], $v['month'], 1)->format('F Y'),
            'generatedAt' => BusinessTime::now()->format('d M Y, h:i A'),
            'departmentLabel' => $this->departmentLabel($deptId),
            'demoDays' => $report['demo_days_excluded'],
            'summary' => $report['summary'],
            'rows' => $report['per_employee'],
        ]);

        return $pdf->download("attendance-report-{$v['year']}-".$this->pad($v['month']).'.pdf');
    }

    public function pdfLeave(Request $request): Response
    {
        $v = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
        ]);
        $deptId = $request->integer('department_id') ?: null;
        $report = $this->reports->leaveReport((int) $v['year'], $deptId, $this->team->employeeIds($request->user()));

        $pdf = Pdf::loadView('reports.leave', [
            'company' => CompanySetting::current()->displayName(),
            'year' => $v['year'],
            'generatedAt' => BusinessTime::now()->format('d M Y, h:i A'),
            'departmentLabel' => $this->departmentLabel($deptId),
            'summary' => $report['summary'],
            'byType' => $report['by_type'],
            'rows' => $report['by_employee'],
        ]);

        return $pdf->download("leave-report-{$v['year']}.pdf");
    }

    public function pdfPayroll(Request $request): Response
    {
        $v = $this->validateMonth($request);
        $report = $this->reports->payrollReport($v['month'], $v['year']);

        if (! $report['has_run']) {
            abort(404, 'No payroll run for this period.');
        }

        $rupees = fn ($n) => 'INR '.number_format((float) $n, 2);

        $pdf = Pdf::loadView('reports.payroll', [
            'company' => CompanySetting::current()->displayName(),
            'periodLabel' => Carbon::create($v['year'], $v['month'], 1)->format('F Y'),
            'generatedAt' => BusinessTime::now()->format('d M Y, h:i A'),
            'status' => $report['status'],
            'summary' => $report['summary'],
            'byDepartment' => $report['by_department'],
            'rows' => $report['per_employee'],
            'rupees' => $rupees,
        ]);

        return $pdf->download("payroll-report-{$v['year']}-".$this->pad($v['month']).'.pdf');
    }

    public function savedIndex(Request $request): JsonResponse
    {
        $type = $request->query('report_type');

        $items = SavedReport::where('user_id', $request->user()->id)
            ->when($type, fn ($q) => $q->where('report_type', $type))
            ->orderBy('name')
            ->get(['id', 'name', 'report_type', 'filters', 'created_at']);

        return response()->json(['data' => $items]);
    }

    public function savedStore(Request $request): JsonResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'report_type' => ['required', Rule::in(['attendance', 'leave', 'payroll'])],
            'filters' => ['required', 'array'],
        ]);

        $saved = SavedReport::create([
            'user_id' => $request->user()->id,
            'name' => $v['name'],
            'report_type' => $v['report_type'],
            'filters' => $v['filters'],
        ]);

        return response()->json(['data' => $saved], 201);
    }

    public function savedDestroy(Request $request, SavedReport $savedReport): JsonResponse
    {
        if ($savedReport->user_id !== $request->user()->id) {
            abort(403);
        }

        $savedReport->delete();

        return response()->json(['message' => 'Saved report deleted.']);
    }

    /**
     * @return array{month: int, year: int}
     */
    private function validateMonth(Request $request): array
    {
        $v = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['nullable', 'exists:departments,id'],
        ]);

        return ['month' => (int) $v['month'], 'year' => (int) $v['year']];
    }

    /**
     * @param  array<int, string>  $headings
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function downloadExcel(array $headings, array $rows, string $title, string $filename): BinaryFileResponse
    {
        return Excel::download(new GenericReportExport($headings, $rows, $title), "{$filename}.xlsx");
    }

    private function departmentLabel(?int $departmentId): ?string
    {
        if (! $departmentId) {
            return null;
        }

        return Department::find($departmentId)?->name;
    }

    private function pad(int $month): string
    {
        return str_pad((string) $month, 2, '0', STR_PAD_LEFT);
    }
}
