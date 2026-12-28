<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\EmployeeProfileService;
use App\Services\LeaveService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeaveController extends Controller
{
    public function __construct(
        private readonly LeaveService $leave,
        private readonly NotificationService $notifications,
        private readonly EmployeeProfileService $profiles,
    ) {}

    /** Admin: list all leave requests. */
    public function index(Request $request): JsonResponse
    {
        $requests = LeaveRequest::query()
            ->with(['employee:id,employee_code,first_name,last_name', 'leaveType:id,name,code', 'approver:id,name'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->employee_id))
            ->latest()
            ->get();

        return response()->json(['data' => $requests]);
    }

    /** Employee: own requests + balances for a year. */
    public function myLeave(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee($request);

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        $year = (int) $request->integer('year', now()->year);

        return response()->json([
            'balances' => $this->leave->ensureBalances($employee, $year),
            'requests' => LeaveRequest::with('leaveType:id,name,code')
                ->where('employee_id', $employee->id)
                ->latest()
                ->get(),
            'profile' => $this->profiles->leaveEligibility($employee),
        ]);
    }

    /** Employee: apply for leave. */
    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee($request);

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        if (! $this->profiles->canApplyLeave($employee)) {
            $eligibility = $this->profiles->leaveEligibility($employee);

            return response()->json([
                'message' => $eligibility['leave_blocked_message'],
            ], 422);
        }

        $validated = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'is_half_day' => ['boolean'],
            'half_day_type' => ['nullable', 'required_if:is_half_day,true', Rule::in(['first_half', 'second_half'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $isHalfDay = $request->boolean('is_half_day');

        if ($isHalfDay && $validated['from_date'] !== $validated['to_date']) {
            throw ValidationException::withMessages([
                'to_date' => ['Half-day leave must be for a single day.'],
            ]);
        }

        $days = $this->leave->calculateDays($validated['from_date'], $validated['to_date'], $isHalfDay);

        $leave = LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type_id' => $validated['leave_type_id'],
            'from_date' => $validated['from_date'],
            'to_date' => $validated['to_date'],
            'is_half_day' => $isHalfDay,
            'half_day_type' => $isHalfDay ? $validated['half_day_type'] : null,
            'days' => $days,
            'reason' => $validated['reason'] ?? null,
            'status' => 'pending',
        ]);

        $employeeName = trim($employee->first_name.' '.($employee->last_name ?? ''));
        $range = Carbon::parse($validated['from_date'])->format('d M');
        if ($validated['from_date'] !== $validated['to_date']) {
            $range .= ' – '.Carbon::parse($validated['to_date'])->format('d M');
        }
        $this->notifications->notifyAdmins(
            'New leave request',
            "{$employeeName} applied for leave ({$range}, {$days} day".($days == 1 ? '' : 's').").",
            '/leave',
            'leave',
        );

        return response()->json([
            'message' => 'Leave request submitted.',
            'data' => $leave->load('leaveType:id,name,code'),
        ], 201);
    }

    /** Admin: approve. */
    public function approve(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        if ($leaveRequest->status !== 'pending') {
            return response()->json(['message' => 'This request is already processed.'], 422);
        }

        DB::transaction(function () use ($leaveRequest, $request) {
            $leaveRequest->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'admin_remarks' => $request->input('admin_remarks'),
            ]);

            $this->leave->applyApproval($leaveRequest->load('leaveType'));
        });

        $this->notifyEmployee($leaveRequest, 'approved', $request->input('admin_remarks'));

        return response()->json(['message' => 'Leave approved.', 'data' => $leaveRequest->fresh()]);
    }

    /** Admin: reject. */
    public function reject(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        if ($leaveRequest->status === 'rejected') {
            return response()->json(['message' => 'This request is already rejected.'], 422);
        }

        DB::transaction(function () use ($leaveRequest, $request) {
            if ($leaveRequest->status === 'approved') {
                $this->leave->reverseApproval($leaveRequest);
            }

            $leaveRequest->update([
                'status' => 'rejected',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'admin_remarks' => $request->input('admin_remarks'),
            ]);
        });

        $this->notifyEmployee($leaveRequest, 'rejected', $request->input('admin_remarks'));

        return response()->json(['message' => 'Leave rejected.', 'data' => $leaveRequest->fresh()]);
    }

    private function notifyEmployee(LeaveRequest $leaveRequest, string $status, ?string $remarks): void
    {
        $userId = $leaveRequest->employee?->user_id
            ?? Employee::whereKey($leaveRequest->employee_id)->value('user_id');

        if (! $userId) {
            return;
        }

        $range = Carbon::parse($leaveRequest->from_date)->format('d M');
        if (! Carbon::parse($leaveRequest->from_date)->isSameDay($leaveRequest->to_date)) {
            $range .= ' – '.Carbon::parse($leaveRequest->to_date)->format('d M');
        }

        $body = "Your leave request ({$range}) was {$status}.";
        if ($remarks) {
            $body .= " Note: {$remarks}";
        }

        $this->notifications->notify(
            $userId,
            'Leave '.$status,
            $body,
            '/my-leave',
            $status === 'approved' ? 'success' : 'warning',
        );
    }

    private function currentEmployee(Request $request): ?Employee
    {
        return Employee::where('user_id', $request->user()->id)->first();
    }
}
