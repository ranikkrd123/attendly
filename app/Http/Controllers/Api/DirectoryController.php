<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectoryController extends Controller
{
    public function stats(): JsonResponse
    {
        return response()->json([
            'total_active' => Employee::where('status', 'active')->count(),
            'departments' => Department::where('is_active', true)->count(),
            'with_manager' => Employee::where('status', 'active')->whereNotNull('manager_id')->count(),
        ]);
    }

    public function filters(): JsonResponse
    {
        return response()->json([
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'designations' => Designation::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $paginated = $this->baseQuery($request)
            ->paginate((int) $request->input('per_page', 12));

        return response()->json([
            'data' => $paginated->getCollection()->map->toDirectoryArray(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'from' => $paginated->firstItem(),
            'to' => $paginated->lastItem(),
            'total' => $paginated->total(),
        ]);
    }

    public function show(Employee $employee): JsonResponse
    {
        if ($employee->status !== 'active') {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $employee->load([
            'department:id,name',
            'designation:id,name',
            'manager:id,employee_code,first_name,last_name,designation_id',
            'manager.designation:id,name',
            'documents' => fn ($q) => $q->where('category', 'profile_photo'),
        ]);

        $directReports = Employee::where('manager_id', $employee->id)
            ->where('status', 'active')
            ->with(['designation:id,name'])
            ->orderBy('first_name')
            ->get()
            ->map->toDirectoryArray();

        return response()->json([
            'data' => [
                ...$employee->toDirectoryArray(),
                'direct_reports' => $directReports,
            ],
        ]);
    }

    public function orgChart(): JsonResponse
    {
        $employees = Employee::query()
            ->where('status', 'active')
            ->with(['department:id,name', 'designation:id,name'])
            ->with(['documents' => fn ($q) => $q->where('category', 'profile_photo')])
            ->orderBy('first_name')
            ->get();

        $byManager = $employees->groupBy('manager_id');
        $hasManagers = $employees->contains(fn (Employee $e) => $e->manager_id !== null);

        if ($hasManagers) {
            $roots = $employees
                ->filter(fn (Employee $e) => ! $e->manager_id || ! $employees->contains('id', $e->manager_id))
                ->values();

            return response()->json([
                'mode' => 'manager',
                'total_active' => $employees->count(),
                'roots' => $roots->map(fn (Employee $e) => $this->buildOrgNode($e, $byManager))->values(),
            ]);
        }

        $byDepartment = $employees->groupBy(fn (Employee $e) => $e->department_id ?? 0);

        $roots = $byDepartment->map(function ($group, $deptId) {
            $dept = $group->first()->department;

            return [
                'id' => 'dept-'.($deptId ?: 'none'),
                'type' => 'department',
                'name' => $dept?->name ?? 'Unassigned',
                'employee_count' => $group->count(),
                'children' => $group->map(fn (Employee $e) => $this->buildOrgNode($e, collect()))->values(),
            ];
        })->sortBy('name')->values();

        return response()->json([
            'mode' => 'department',
            'total_active' => $employees->count(),
            'roots' => $roots,
        ]);
    }

    /** @param  \Illuminate\Support\Collection<int|string, \Illuminate\Support\Collection<int, Employee>>  $byManager */
    private function buildOrgNode(Employee $employee, $byManager): array
    {
        $children = ($byManager->get($employee->id) ?? collect())
            ->map(fn (Employee $child) => $this->buildOrgNode($child, $byManager))
            ->values();

        return [
            'id' => $employee->id,
            'type' => 'employee',
            'employee_code' => $employee->employee_code,
            'name' => $employee->full_name,
            'initials' => $this->initials($employee),
            'has_profile_photo' => $employee->hasProfilePhoto(),
            'designation' => $employee->designation?->name,
            'department' => $employee->department?->name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'direct_reports_count' => $children->count(),
            'children' => $children,
        ];
    }

    private function initials(Employee $employee): string
    {
        $f = $employee->first_name[0] ?? '';
        $l = $employee->last_name[0] ?? '';

        return strtoupper($f.$l) ?: '?';
    }

    private function baseQuery(Request $request)
    {
        return Employee::query()
            ->where('status', 'active')
            ->with([
                'department:id,name',
                'designation:id,name',
                'manager:id,first_name,last_name',
                'documents' => fn ($q) => $q->where('category', 'profile_photo'),
            ])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('employee_code', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                });
            })
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->department_id))
            ->when($request->filled('designation_id'), fn ($q) => $q->where('designation_id', $request->designation_id))
            ->orderBy('first_name')
            ->orderBy('last_name');
    }
}
