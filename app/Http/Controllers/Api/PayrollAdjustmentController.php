<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollAdjustmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $adjustments = PayrollAdjustment::with('employee:id,employee_code,first_name,last_name')
            ->where('month', $validated['month'])
            ->where('year', $validated['year'])
            ->orderBy('employee_id')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $adjustments]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'employee_id' => ['required', 'exists:employees,id'],
            'category' => ['required', 'in:earning,deduction'],
            'name' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        if ($this->isLocked($validated['month'], $validated['year'])) {
            return response()->json(['message' => 'Payroll for this month is locked.'], 422);
        }

        $adjustment = PayrollAdjustment::create($validated + ['created_by' => $request->user()->id]);

        return response()->json([
            'message' => 'Adjustment added.',
            'data' => $adjustment->load('employee:id,employee_code,first_name,last_name'),
        ], 201);
    }

    public function destroy(PayrollAdjustment $payrollAdjustment): JsonResponse
    {
        if ($this->isLocked($payrollAdjustment->month, $payrollAdjustment->year)) {
            return response()->json(['message' => 'Payroll for this month is locked.'], 422);
        }

        $payrollAdjustment->delete();

        return response()->json(['message' => 'Adjustment removed.']);
    }

    private function isLocked(int $month, int $year): bool
    {
        return PayrollRun::where('month', $month)
            ->where('year', $year)
            ->where('status', 'locked')
            ->exists();
    }
}
