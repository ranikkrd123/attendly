<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\Payslip;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PayslipController extends Controller
{
    /** Employee: list own payslips (locked runs only, without demonstration payroll). */
    public function my(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        $payslips = Payslip::with('payrollRun:id,status')
            ->where('employee_id', $employee->id)
            ->whereHas('payrollRun', fn ($q) => $q->where('status', 'locked')->withoutDemo())
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        return response()->json(['data' => $payslips]);
    }

    public function show(Request $request, Payslip $payslip): JsonResponse
    {
        $this->authorizeAccess($request, $payslip);

        $payslip->load([
            'employee:id,employee_code,first_name,last_name,department_id,designation_id',
            'employee.department:id,name',
            'employee.designation:id,name',
            'payrollRun:id,status,month,year',
            'payrollRun.classification',
        ]);

        return response()->json(['data' => $payslip]);
    }

    public function pdf(Request $request, Payslip $payslip): Response|HttpResponse
    {
        $this->authorizeAccess($request, $payslip);

        $payslip->load([
            'employee:id,employee_code,first_name,last_name,department_id,designation_id',
            'employee.department:id,name',
            'employee.designation:id,name',
            'payrollRun:id,status,month,year',
            'payrollRun.classification',
        ]);

        $pdf = Pdf::loadView('payslip', [
            'payslip' => $payslip,
            'company' => CompanySetting::current()->displayName(),
            'monthLabel' => \Carbon\Carbon::create($payslip->year, $payslip->month, 1)->format('F Y'),
        ]);

        $filename = "payslip-{$payslip->employee->employee_code}-{$payslip->year}-".str_pad((string) $payslip->month, 2, '0', STR_PAD_LEFT).'.pdf';

        return $pdf->download($filename);
    }

    private function authorizeAccess(Request $request, Payslip $payslip): void
    {
        $user = $request->user();

        if ($user->isAdmin() && $user->hasPermission('payroll.view')) {
            return;
        }

        $ownsPayslip = Employee::where('user_id', $user->id)
            ->where('id', $payslip->employee_id)
            ->exists();

        // Employees may only see their own payslips from locked runs.
        abort_unless($ownsPayslip && $payslip->payrollRun?->status === 'locked', 403, 'Unauthorized.');
    }
}
