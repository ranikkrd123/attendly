<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PayrollAdjustment;
use App\Services\AuditService;
use App\Services\PeriodLockService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollAdjustmentController extends Controller
{
    public function __construct(
        private readonly PeriodLockService $periods,
        private readonly AuditService $audit,
    ) {}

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

        $adjustment = DB::transaction(function () use ($validated, $request) {
            $this->periods->assertOpen([Carbon::create($validated['year'], $validated['month'], 1)]);
            $adjustment = PayrollAdjustment::create($validated + ['created_by' => $request->user()->id]);
            $this->audit->log('payroll.adjustment_added', $adjustment, null, $validated);

            return $adjustment;
        });

        return response()->json([
            'message' => 'Adjustment added.',
            'data' => $adjustment->load('employee:id,employee_code,first_name,last_name'),
        ], 201);
    }

    public function destroy(PayrollAdjustment $payrollAdjustment): JsonResponse
    {
        DB::transaction(function () use ($payrollAdjustment) {
            $this->periods->assertOpen([Carbon::create($payrollAdjustment->year, $payrollAdjustment->month, 1)]);
            $this->audit->log('payroll.adjustment_removed', $payrollAdjustment, $payrollAdjustment->attributesToArray());
            $payrollAdjustment->delete();
        });

        return response()->json(['message' => 'Adjustment removed.']);
    }
}
