<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\EmployeeProfileService;
use App\Services\AuditService;
use App\Services\LeaveService;
use App\Services\TeamScopeService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeaveController extends Controller
{
    public function __construct(
        private readonly LeaveService $leave,
        private readonly NotificationService $notifications,
        private readonly EmployeeProfileService $profiles,
        private readonly TeamScopeService $team,
        private readonly AuditService $audit,
    ) {}

    /** Leave requests of everyone the user may see. */
    public function index(Request $request): JsonResponse
    {
        $visible = $this->team->employeeIds($request->user());

        $requests = LeaveRequest::query()
            ->with(['employee:id,employee_code,first_name,last_name', 'leaveType:id,name,code', 'approver:id,name'])
            ->when($visible !== null, fn ($q) => $q->whereIn('employee_id', $visible))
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

        $year = (int) $request->integer('year', BusinessTime::today()->year);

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
            'exception_requested' => ['boolean'],
        ]);

        if ($request->boolean('is_half_day') && $validated['from_date'] !== $validated['to_date']) {
            throw ValidationException::withMessages([
                'to_date' => ['Half-day leave must be for a single day.'],
            ]);
        }

        if (Carbon::parse($validated['from_date'])->diffInDays(Carbon::parse($validated['to_date'])) > 365) {
            throw ValidationException::withMessages(['to_date' => ['A request cannot be longer than one year.']]);
        }

        $leave = $this->leave->submit($employee, $validated);
        $days = (float) $leave->days;

        $this->audit->log('leave.submitted', $leave, null, $this->summary($leave));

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
            'leave.approve',
        );

        return response()->json([
            'message' => 'Leave request submitted.',
            'data' => $leave->load('leaveType:id,name,code'),
        ], 201);
    }

    public function approve(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $validated = $request->validate([
            'admin_remarks' => ['nullable', 'string', 'max:500'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->assertCanDecide($request, $leaveRequest);
        $override = $validated['override_reason'] ?? null;

        abort_if(filled($override) && ! $request->user()->hasPermission('leave.override'), 403, 'You cannot approve leave beyond the available balance.');

        $leave = $this->leave->approve($leaveRequest, $request->user(), $validated['admin_remarks'] ?? null, $override);

        $this->audit->log('leave.approved', $leave, ['status' => 'pending'], $this->summary($leave), $leave->override_reason);
        $this->notifyEmployee($leave, 'approved', $leave->admin_remarks);

        return response()->json(['message' => 'Leave approved.', 'data' => $leave->fresh()]);
    }

    public function reject(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $validated = $request->validate(['admin_remarks' => ['nullable', 'string', 'max:500']]);

        $this->assertCanDecide($request, $leaveRequest);
        $leave = $this->leave->reject($leaveRequest, $request->user(), $validated['admin_remarks'] ?? null);

        $this->audit->log('leave.rejected', $leave, ['status' => 'pending'], $this->summary($leave), $leave->admin_remarks);
        $this->notifyEmployee($leave, 'rejected', $leave->admin_remarks);

        return response()->json(['message' => 'Leave rejected.', 'data' => $leave->fresh()]);
    }

    /** Employees may withdraw their own pending request. Approved leave needs an approver. */
    public function cancel(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $user = $request->user();
        $isOwn = $this->currentEmployee($request)?->id === $leaveRequest->employee_id;

        if (! ($isOwn && $leaveRequest->status === 'pending')) {
            abort_unless($user->hasPermission('leave.approve'), 403, $isOwn
                ? 'Ask HR or your manager to cancel leave that has been approved.'
                : 'You do not have permission to do this.');
            $this->assertCanDecide($request, $leaveRequest);
        }

        $was = $leaveRequest->status;
        $leave = $this->leave->cancel($leaveRequest, $user, $validated['reason'] ?? null);

        $this->audit->log('leave.cancelled', $leave, ['status' => $was], $this->summary($leave), $leave->cancel_reason);

        if (! $isOwn) {
            $this->notifyEmployee($leave, 'cancelled', $leave->cancel_reason);
        }

        return response()->json(['message' => 'Leave cancelled.', 'data' => $leave->fresh()]);
    }

    private function assertCanDecide(Request $request, LeaveRequest $leave): void
    {
        $user = $request->user();
        $isOwn = $this->currentEmployee($request)?->id === $leave->employee_id;

        abort_if($isOwn && ! $user->isSuperAdmin(), 403, 'You cannot decide your own leave.');
        $this->team->assertCanSee($user, $leave->employee_id);
    }

    /** @return array<string, mixed> */
    private function summary(LeaveRequest $leave): array
    {
        return [
            'status' => $leave->status,
            'leave_type_id' => $leave->leave_type_id,
            'from_date' => $leave->from_date->format('Y-m-d'),
            'to_date' => $leave->to_date->format('Y-m-d'),
            'days' => (float) $leave->days,
            'exception_requested' => (bool) $leave->exception_requested,
        ];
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
