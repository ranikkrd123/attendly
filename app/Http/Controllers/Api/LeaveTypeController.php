<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeaveTypeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => LeaveType::orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', 'unique:leave_types,code'],
            'default_days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_paid' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $type = LeaveType::create($validated);

        return response()->json(['message' => 'Leave type created.', 'data' => $type], 201);
    }

    public function update(Request $request, LeaveType $leaveType): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', Rule::unique('leave_types', 'code')->ignore($leaveType->id)],
            'default_days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_paid' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $leaveType->update($validated);

        return response()->json(['message' => 'Leave type updated.', 'data' => $leaveType->fresh()]);
    }

    public function destroy(LeaveType $leaveType): JsonResponse
    {
        if ($leaveType->leaveRequests()->exists()) {
            return response()->json(['message' => 'Cannot delete a leave type that has requests.'], 422);
        }

        $leaveType->delete();

        return response()->json(['message' => 'Leave type deleted.']);
    }
}
