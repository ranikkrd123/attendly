<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Services\AccountAccessService;
use App\Services\AuditService;
use App\Services\EmployeeProfileService;
use App\Services\InvitationService;
use App\Services\RoleGuardService;
use App\Services\SalaryStructureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeProfileService $profiles,
        private readonly SalaryStructureService $structures,
        private readonly AccountAccessService $access,
        private readonly RoleGuardService $guard,
        private readonly AuditService $audit,
        private readonly InvitationService $invitations,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $employees = Employee::query()
            ->with([
                'department:id,name',
                'designation:id,name',
                'shift:id,name',
                'manager:id,first_name,last_name',
                'user:id,invited_at',
                'documents' => fn ($q) => $q->whereIn('category', array_keys(config('employee_profile.document_slots', []))),
            ])
            ->withExists(['salaryStructures as has_salary_structure' => fn ($q) => $q->where('is_active', true)])
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->search;
                $q->where(function ($sub) use ($search) {
                    $sub->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('employee_code', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->department_id))
            ->when($request->filled('designation_id'), fn ($q) => $q->where('designation_id', $request->designation_id))
            ->when($request->filled('shift_id'), fn ($q) => $q->where('shift_id', $request->shift_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderBy('employee_code')
            ->paginate($request->integer('per_page', 15));

        $employees->getCollection()->transform(function (Employee $employee) {
            $summary = $this->profiles->summary($employee);
            $employee->profile_completion_percent = $summary['percent'];
            $employee->profile_is_complete = $summary['is_complete'];
            $employee->has_profile_photo = $employee->hasProfilePhoto();

            return $employee;
        });

        return response()->json($employees);
    }

    public function formData(): JsonResponse
    {
        return response()->json([
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'designations' => Designation::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'shifts' => Shift::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'managers' => Employee::where('status', 'active')
                ->orderBy('first_name')
                ->get(['id', 'employee_code', 'first_name', 'last_name']),
        ]);
    }

    public function stats(): JsonResponse
    {
        $today = BusinessTime::todayString();
        $monthStart = BusinessTime::today()->startOfMonth()->toDateString();

        $onLeave = \App\Models\LeaveRequest::where('status', 'approved')
            ->whereDate('from_date', '<=', $today)
            ->whereDate('to_date', '>=', $today)
            ->distinct('employee_id')
            ->count('employee_id');

        return response()->json([
            'total' => Employee::count(),
            'active' => Employee::where('status', 'active')->count(),
            'inactive' => Employee::where('status', 'inactive')->count(),
            'on_leave' => $onLeave,
            'new_this_month' => Employee::whereNotNull('joining_date')
                ->whereDate('joining_date', '>=', $monthStart)
                ->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateEmployee($request);
        $salary = $this->salaryInput($request);

        $employee = DB::transaction(function () use ($validated, $request, $salary) {
            $user = null;

            if ($request->boolean('create_account')) {
                $user = $this->createLogin($validated);
            }

            $employee = Employee::create([
                ...collect($validated)->except(['password', 'create_account', 'send_invitation', 'salary_structure'])->toArray(),
                'user_id' => $user?->id,
            ]);

            if ($salary) {
                $this->structures->create($employee, $salary);
            }

            $this->audit->log('employee.created', $employee, null, $employee->attributesToArray());

            return $employee;
        });

        $invited = $this->invite($request, $employee, isNewLogin: (bool) $employee->user_id);

        return response()->json([
            'message' => 'Employee created successfully.'.$this->invitationNote($invited),
            'invitation_sent' => $invited,
            'data' => $employee->load(['department:id,name', 'designation:id,name', 'shift:id,name']),
        ], 201);
    }

    public function show(Request $request, Employee $employee): JsonResponse
    {
        $canSeeSalary = $request->user()->hasPermission('salary_structures.view');
        $canSeeDocuments = $request->user()->hasPermission('documents.view');

        $employee->load([
            'department:id,name',
            'designation:id,name',
            'shift:id,name',
            'manager:id,first_name,last_name',
            'user:id,email,role,invited_at',
            'documents',
        ]);

        $structure = $canSeeSalary
            ? $employee->salaryStructures()->where('is_active', true)->with('components')->orderByDesc('effective_from')->first()
            : null;
        $profile = $canSeeDocuments ? $this->profiles->calculate($employee) : $this->profiles->summary($employee) + ['items' => []];

        return response()->json([
            'data' => array_merge($employee->makeHidden($canSeeDocuments ? [] : ['documents'])->toArray(), [
                'can_view_salary' => $canSeeSalary,
                'has_profile_photo' => $employee->hasProfilePhoto(),
                'department' => $employee->department,
                'designation' => $employee->designation,
                'shift' => $employee->shift,
                'manager' => $employee->manager,
                'user' => $employee->user,
                'salary_summary' => $structure ? [
                    'structure_id' => $structure->id,
                    'effective_from' => $structure->effective_from->format('Y-m-d'),
                    'gross' => $structure->grossEarnings(),
                    'deductions' => $structure->totalDeductions(),
                    'net' => $structure->grossEarnings() - $structure->totalDeductions(),
                    'pf_applicable' => $structure->pf_applicable,
                    'esi_applicable' => $structure->esi_applicable,
                    'pt_applicable' => $structure->pt_applicable,
                    'tds_amount' => (float) $structure->tds_amount,
                    'components' => $structure->components->map(fn ($c) => [
                        'category' => $c->category,
                        'name' => $c->name,
                        'amount' => (float) $c->amount,
                    ])->values(),
                ] : null,
                'profile' => $profile,
            ]),
        ]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $validated = $this->validateEmployee($request, $employee);
        $salary = $this->salaryInput($request);

        if ($validated['status'] !== $employee->status) {
            throw ValidationException::withMessages(['status' => ['Use Archive or Restore to change whether an employee is active.']]);
        }

        if ($employee->user) {
            $this->guard->assertCanManageUser($request->user(), $employee->user);
        }

        $hadLogin = (bool) $employee->user_id;

        DB::transaction(function () use ($employee, $validated, $request, $salary) {
            $before = $employee->attributesToArray();
            $employee->update(collect($validated)->except(['password', 'create_account', 'send_invitation', 'salary_structure'])->toArray());

            if ($employee->user) {
                // A link sent to the old address must not work once the address changes.
                if ($employee->user->email !== $validated['email']) {
                    $this->access->cancelPasswordLinks($employee->user);
                }

                $employee->user->update([
                    'name' => $employee->full_name,
                    'email' => $validated['email'],
                ]);
            } elseif ($request->boolean('create_account')) {
                $employee->update(['user_id' => $this->createLogin($validated)->id]);
            }

            if ($salary) {
                $this->structures->create($employee, $salary);
            }

            $this->audit->logChanges('employee.updated', $employee, $before);
        });

        $invited = $this->invite($request, $employee, isNewLogin: ! $hadLogin && $employee->user_id);

        return response()->json([
            'message' => 'Employee updated successfully.'.$this->invitationNote($invited),
            'invitation_sent' => $invited,
            'data' => $employee->fresh()->load(['department:id,name', 'designation:id,name', 'shift:id,name']),
        ]);
    }

    /** Record that someone has left. Their history stays and their access ends at once. */
    public function archive(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'exit_date' => ['required', 'date', 'before_or_equal:'.BusinessTime::todayString()],
            'reason' => ['required', 'string', 'max:500'],
        ], ['exit_date.before_or_equal' => 'Archive the employee on or after their last working day.']);

        if ($employee->user) {
            abort_if($employee->user->is($request->user()), 403, 'You cannot archive your own record.');
            $this->guard->assertCanManageUser($request->user(), $employee->user);
        }

        DB::transaction(function () use ($employee, $validated, $request) {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            abort_if($employee->status !== 'active', 422, 'This employee is already archived.');

            if ($employee->joining_date && $employee->joining_date->gt($validated['exit_date'])) {
                throw ValidationException::withMessages(['exit_date' => ['The exit date is before the joining date.']]);
            }

            $before = $employee->attributesToArray();
            $employee->update([
                'status' => 'inactive',
                'exit_date' => $validated['exit_date'],
                'exit_reason' => $validated['reason'],
                'archived_at' => now(),
                'archived_by' => $request->user()->id,
            ]);

            if ($employee->user) {
                $this->access->deactivate($employee->user);
            }

            $this->audit->logChanges('employee.archived', $employee, $before, $validated['reason']);
        });

        return response()->json(['message' => 'Employee archived. Their login is disabled and their records are kept.', 'data' => $employee->fresh()]);
    }

    public function restore(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        if ($employee->user) {
            $this->guard->assertCanManageUser($request->user(), $employee->user);
        }

        DB::transaction(function () use ($employee, $validated) {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            abort_if($employee->status === 'active', 422, 'This employee is already active.');

            $before = $employee->attributesToArray();
            $employee->update(['status' => 'active', 'exit_date' => null, 'exit_reason' => null, 'archived_at' => null, 'archived_by' => null]);

            if ($employee->user) {
                $this->access->activate($employee->user);
            }

            $this->audit->logChanges('employee.restored', $employee, $before, $validated['reason']);
        });

        return response()->json(['message' => 'Employee restored.', 'data' => $employee->fresh()]);
    }

    /** @param  array<string, mixed>  $validated */
    private function createLogin(array $validated): User
    {
        return User::create([
            'name' => trim($validated['first_name'].' '.($validated['last_name'] ?? '')),
            'email' => $validated['email'],
            // An invited employee chooses their own, so nobody ever knows this one.
            'password' => Hash::make(($validated['send_invitation'] ?? false) ? Str::random(40) : $validated['password']),
            'role' => 'employee',
            'role_id' => Role::where('slug', 'employee')->value('id'),
            'email_verified_at' => now(),
        ]);
    }

    /** Null when no invitation was asked for. */
    private function invite(Request $request, Employee $employee, bool $isNewLogin): ?bool
    {
        if (! $isNewLogin || ! $request->boolean('send_invitation')) {
            return null;
        }

        return $this->invitations->send(User::findOrFail($employee->user_id));
    }

    /** Send a new link to someone who has not chosen a password yet. The earlier link stops working. */
    public function resendInvitation(Request $request, Employee $employee): JsonResponse
    {
        $user = $this->invitedUser($request, $employee);
        abort_unless($user->canSignIn(), 422, 'This account is inactive.');

        $sent = $this->invitations->send($user);

        return response()->json([
            'message' => $sent ? 'A new invitation has been sent. The earlier link no longer works.' : 'The invitation email could not be sent. Check the mail settings.',
            'invitation_sent' => $sent,
        ], $sent ? 200 : 502);
    }

    public function revokeInvitation(Request $request, Employee $employee): JsonResponse
    {
        $this->invitations->revoke($this->invitedUser($request, $employee));

        return response()->json(['message' => 'Invitation revoked. The emailed link no longer works.']);
    }

    private function invitedUser(Request $request, Employee $employee): User
    {
        abort_unless($employee->user, 422, 'This employee has no login.');
        $this->guard->assertCanManageUser($request->user(), $employee->user);
        abort_unless($employee->user->invited_at, 422, 'This employee has no open invitation. They can use "Forgot password".');

        return $employee->user;
    }

    private function invitationNote(?bool $sent): string
    {
        return match ($sent) {
            null => '',
            true => ' An invitation email has been sent.',
            false => ' The invitation email could not be sent. Ask the employee to use "Forgot password" on the sign-in page.',
        };
    }

    private function validateEmployee(Request $request, ?Employee $employee = null): array
    {
        $employeeId = $employee?->id;
        $needsLogin = $request->boolean('create_account') && ! $employee?->user_id;

        return $request->validate([
            'employee_code' => ['required', 'string', 'max:50', Rule::unique('employees', 'employee_code')->ignore($employeeId)],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('employees', 'email')->ignore($employeeId),
                ...($employee?->user_id || $needsLogin ? [Rule::unique('users', 'email')->ignore($employee?->user_id)] : [])],
            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp_phone' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_no' => ['nullable', 'string', 'max:30'],
            'bank_ifsc' => ['nullable', 'string', 'max:15'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'designation_id' => ['nullable', 'exists:designations,id'],
            'employment_type' => ['nullable', Rule::in(Employee::EMPLOYMENT_TYPES)],
            'manager_id' => array_values(array_filter([
                'nullable',
                'exists:employees,id',
                $employeeId ? Rule::notIn([$employeeId]) : null,
            ])),
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'joining_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in($employee ? ['active', 'inactive'] : ['active'])],
            'create_account' => ['boolean'],
            'send_invitation' => ['boolean'],
            'password' => [$needsLogin && ! $request->boolean('send_invitation') ? 'required' : 'nullable', 'string', PasswordRule::defaults()],
            'salary_structure' => ['sometimes', 'array'],
            'salary_structure.enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed>|null */
    private function salaryInput(Request $request): ?array
    {
        if (! $request->boolean('salary_structure.enabled')) {
            return null;
        }

        abort_unless($request->user()->hasPermission('salary_structures.create'), 403, 'You do not have permission to set salaries.');

        return $request->validate([
            'salary_structure.effective_from' => ['required', 'date'],
            'salary_structure.remarks' => ['nullable', 'string', 'max:255'],
            'salary_structure.pf_applicable' => ['required', 'boolean'],
            'salary_structure.esi_applicable' => ['required', 'boolean'],
            'salary_structure.pt_applicable' => ['required', 'boolean'],
            'salary_structure.tds_amount' => ['required', 'numeric', 'min:0'],
            'salary_structure.components' => ['required', 'array', 'min:1'],
            'salary_structure.components.*.category' => ['required', 'in:earning,deduction'],
            'salary_structure.components.*.name' => ['required', 'string', 'max:100'],
            'salary_structure.components.*.amount' => ['required', 'numeric', 'min:0'],
        ])['salary_structure'];
    }
}
