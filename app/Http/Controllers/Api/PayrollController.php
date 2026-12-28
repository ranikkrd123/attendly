<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PayrollRun;
use App\Services\NotificationService;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payroll,
        private readonly NotificationService $notifications,
    ) {}

    public function index(): JsonResponse
    {
        $runs = PayrollRun::withCount('payslips')
            ->withSum('payslips as total_net', 'net_pay')
            ->with(['generatedBy:id,name', 'lockedBy:id,name'])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        return response()->json(['data' => $runs]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        try {
            $result = $this->payroll->generateRun(
                (int) $validated['month'],
                (int) $validated['year'],
                $request->user()->id,
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "Payroll generated for {$result['generated']} employee(s).",
            'generated' => $result['generated'],
            'skipped' => $result['skipped'],
            'run' => $result['run'],
        ], 201);
    }

    public function show(PayrollRun $payrollRun): JsonResponse
    {
        $payrollRun->load([
            'generatedBy:id,name',
            'lockedBy:id,name',
            'payslips.employee:id,employee_code,first_name,last_name,department_id',
            'payslips.employee.department:id,name',
        ]);

        return response()->json(['data' => $payrollRun]);
    }

    public function lock(Request $request, PayrollRun $payrollRun): JsonResponse
    {
        if ($payrollRun->isLocked()) {
            return response()->json(['message' => 'Payroll is already locked.'], 422);
        }

        if ($payrollRun->payslips()->count() === 0) {
            return response()->json(['message' => 'Cannot lock an empty payroll run.'], 422);
        }

        $run = $this->payroll->lockRun($payrollRun, $request->user()->id);

        $period = Carbon::create($run->year, $run->month, 1)->format('F Y');
        $run->load('payslips.employee.user:id');
        foreach ($run->payslips as $payslip) {
            $userId = $payslip->employee?->user?->id;
            if ($userId) {
                $this->notifications->notify(
                    $userId,
                    'Payslip available',
                    "Your payslip for {$period} is now available.",
                    '/my-payslips',
                    'payroll',
                );
            }
        }

        return response()->json(['message' => 'Payroll locked.', 'run' => $run]);
    }

    public function destroy(PayrollRun $payrollRun): JsonResponse
    {
        if ($payrollRun->isLocked()) {
            return response()->json(['message' => 'Locked payroll cannot be deleted.'], 422);
        }

        $payrollRun->delete();

        return response()->json(['message' => 'Draft payroll deleted.']);
    }

    public function bankAdvice(PayrollRun $payrollRun)
    {
        $payrollRun->load([
            'payslips.employee:id,employee_code,first_name,last_name,bank_name,bank_account_no,bank_ifsc',
        ]);

        $rows = [];
        $total = 0.0;

        foreach ($payrollRun->payslips->sortBy('employee.employee_code') as $payslip) {
            $emp = $payslip->employee;
            $name = trim(($emp->first_name ?? '').' '.($emp->last_name ?? ''));
            $total += (float) $payslip->net_pay;

            $rows[] = [
                $emp->employee_code,
                $name,
                $emp->bank_name ?: '—',
                $emp->bank_account_no ?: '—',
                $emp->bank_ifsc ?: '—',
                number_format((float) $payslip->net_pay, 2, '.', ''),
            ];
        }

        $rows[] = ['', '', '', '', 'TOTAL', number_format($total, 2, '.', '')];

        $period = Carbon::create($payrollRun->year, $payrollRun->month, 1)->format('F_Y');
        $headings = ['Emp Code', 'Employee Name', 'Bank', 'Account No.', 'IFSC', 'Net Pay'];

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\GenericReportExport($headings, $rows, 'Bank Advice'),
            "bank-advice-{$period}.xlsx",
        );
    }
}
