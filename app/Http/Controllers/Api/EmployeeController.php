<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\SalaryStructure;
use App\Models\Shift;
use App\Models\User;
use App\Services\EmployeeProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeProfileService $profiles,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $employees = Employee::query()
            ->with([
                'department:id,name',
                'designation:id,name',
                'shift:id,name',
                'manager:id,first_name,last_name',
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
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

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

        $employee = DB::transaction(function () use ($validated, $request) {
            $user = null;

            if ($request->boolean('create_account')) {
                $user = User::create([
                    'name' => trim($validated['first_name'].' '.($validated['last_name'] ?? '')),
                    'email' => $validated['email'],
                    'password' => Hash::make($request->input('password', 'password')),
                    'role' => 'employee',
                    'email_verified_at' => now(),
                ]);
            }

            $employee = Employee::create([
                ...collect($validated)->except(['password', 'create_account', 'salary_structure'])->toArray(),
                'user_id' => $user?->id,
            ]);

            if ($request->boolean('salary_structure.enabled')) {
                $this->saveSalaryStructure($employee, $this->validateSalaryStructure($request));
            }

            return $employee;
        });

        return response()->json([
            'message' => 'Employee created successfully.',
            'data' => $employee->load(['department:id,name', 'designation:id,name', 'shift:id,name']),
        ], 201);
    }

    public function show(Employee $employee): JsonResponse
    {
        $employee->load([
            'department:id,name',
            'designation:id,name',
            'shift:id,name',
            'manager:id,first_name,last_name',
            'user:id,email,role',
            'documents',
        ]);

        $structure = $employee->salaryStructures()
            ->where('is_active', true)
            ->with('components')
            ->orderByDesc('effective_from')
            ->first();

        return response()->json([
            'data' => array_merge($employee->toArray(), [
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
                'profile' => $this->profiles->calculate($employee),
            ]),
        ]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $validated = $this->validateEmployee($request, $employee);

        DB::transaction(function () use ($employee, $validated, $request) {
            $employee->update(collect($validated)->except(['password', 'create_account', 'salary_structure'])->toArray());

            $fullName = trim($validated['first_name'].' '.($validated['last_name'] ?? ''));

            if ($employee->user) {
                $employee->user->update([
                    'name' => $fullName,
                    'email' => $validated['email'],
                ]);
            } elseif ($request->boolean('create_account')) {
                $user = User::create([
                    'name' => $fullName,
                    'email' => $validated['email'],
                    'password' => Hash::make($request->input('password', 'password')),
                    'role' => 'employee',
                    'email_verified_at' => now(),
                ]);
                $employee->update(['user_id' => $user->id]);
            }

            if ($request->boolean('salary_structure.enabled')) {
                $this->saveSalaryStructure($employee, $this->validateSalaryStructure($request));
            }
        });

        return response()->json([
            'message' => 'Employee updated successfully.',
            'data' => $employee->fresh()->load(['department:id,name', 'designation:id,name', 'shift:id,name']),
        ]);
    }

    public function destroy(Employee $employee): JsonResponse
    {
        DB::transaction(function () use ($employee) {
            $employee->user?->delete();
            $employee->delete();
        });

        return response()->json(['message' => 'Employee deleted successfully.']);
    }

    private function validateEmployee(Request $request, ?Employee $employee = null): array
    {
        $employeeId = $employee?->id;

        return $request->validate([
            'employee_code' => ['required', 'string', 'max:50', Rule::unique('employees', 'employee_code')->ignore($employeeId)],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('employees', 'email')->ignore($employeeId)],
            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp_phone' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_no' => ['nullable', 'string', 'max:30'],
            'bank_ifsc' => ['nullable', 'string', 'max:15'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'designation_id' => ['nullable', 'exists:designations,id'],
            'manager_id' => array_values(array_filter([
                'nullable',
                'exists:employees,id',
                $employeeId ? Rule::notIn([$employeeId]) : null,
            ])),
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'joining_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'create_account' => ['boolean'],
            'password' => ['nullable', 'string', 'min:8'],
            'salary_structure' => ['sometimes', 'array'],
            'salary_structure.enabled' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validateSalaryStructure(Request $request): array
    {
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
        ]);
    }

    /** @param  array<string, mixed>  $validated  Keys prefixed with salary_structure. */
    private function saveSalaryStructure(Employee $employee, array $validated): void
    {
        $payload = $validated['salary_structure'];

        $employee->salaryStructures()->where('is_active', true)->update(['is_active' => false]);

        $structure = $employee->salaryStructures()->create([
            'effective_from' => $payload['effective_from'],
            'is_active' => true,
            'remarks' => $payload['remarks'] ?? null,
            'pf_applicable' => $payload['pf_applicable'],
            'esi_applicable' => $payload['esi_applicable'],
            'pt_applicable' => $payload['pt_applicable'],
            'tds_amount' => $payload['tds_amount'],
        ]);

        foreach (array_values($payload['components']) as $i => $component) {
            $structure->components()->create([
                'category' => $component['category'],
                'name' => $component['name'],
                'amount' => $component['amount'],
                'sort_order' => $i,
            ]);
        }
    }
}
