<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PayrollRun;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payroll,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $runs = PayrollRun::withCount('payslips')
            ->withSum('payslips as total_net', 'net_pay')
            ->with(['generatedBy:id,name', 'lockedBy:id,name', 'classification'])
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

        $this->audit->log('payroll.generated', $result['run'], null, [
            'month' => $result['run']->month, 'year' => $result['run']->year, 'payslips' => $result['generated'],
        ]);

        return response()->json([
            'message' => "Payroll generated for {$result['generated']} employee(s).",
            'generated' => $result['generated'],
            'skipped' => $result['skipped'],
            'warnings' => $result['warnings'],
            'run' => $result['run'],
        ], 201);
    }

    public function show(PayrollRun $payrollRun): JsonResponse
    {
        $payrollRun->load([
            'generatedBy:id,name',
            'lockedBy:id,name',
            'classification',
            'payslips.employee:id,employee_code,first_name,last_name,department_id',
            'payslips.employee.department:id,name',
        ]);

        return response()->json(['data' => $payrollRun]);
    }

    public function lock(Request $request, PayrollRun $payrollRun): JsonResponse
    {
        try {
            $run = $this->payroll->lockRun($payrollRun, $request->user()->id);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->audit->log('payroll.locked', $run, ['status' => 'draft'], [
            'status' => 'locked', 'month' => $run->month, 'year' => $run->year,
            'payslips' => $run->payslips()->count(), 'total_net' => (float) $run->payslips()->sum('net_pay'),
        ]);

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
        DB::transaction(function () use ($payrollRun) {
            $run = PayrollRun::lockForUpdate()->findOrFail($payrollRun->id);
            abort_if($run->isLocked(), 422, 'Locked payroll cannot be deleted.');
            abort_if($run->isFrozen(), 422, 'This payroll is marked '.$run->classification?->label.' and cannot be deleted.');

            $this->audit->log('payroll.draft_deleted', $run, [
                'month' => $run->month, 'year' => $run->year, 'payslips' => $run->payslips()->count(),
            ]);
            $run->delete();
        });

        return response()->json(['message' => 'Draft payroll deleted.']);
    }

    public function bankAdvice(PayrollRun $payrollRun)
    {
        abort_unless($payrollRun->isLocked(), 422, 'Bank advice is only available for locked payroll.');
        abort_if($payrollRun->isFrozen(), 422, 'This payroll is not confirmed as real, so it cannot be paid.');
        $this->audit->log('payroll.bank_advice_downloaded', $payrollRun);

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
