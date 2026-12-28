<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SalaryStructure;
use App\Services\SalaryStructureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalaryStructureController extends Controller
{
    public function __construct(private readonly SalaryStructureService $structures) {}

    /** List employees with their active structure summary. */
    public function index(Request $request): JsonResponse
    {
        $employees = Employee::query()
            ->with([
                'department:id,name',
                'designation:id,name',
                'salaryStructures' => fn ($q) => $q->where('is_active', true)->with('components')->orderByDesc('effective_from'),
            ])
            ->where('status', 'active')
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn ($w) => $w->where('first_name', 'like', "%{$s}%")
                    ->orWhere('last_name', 'like', "%{$s}%")
                    ->orWhere('employee_code', 'like', "%{$s}%"));
            })
            ->orderBy('employee_code')
            ->get()
            ->map(function (Employee $e) {
                $structure = $e->salaryStructures->first();

                return [
                    'employee_id' => $e->id,
                    'employee_code' => $e->employee_code,
                    'name' => trim($e->first_name.' '.($e->last_name ?? '')),
                    'department' => $e->department?->name,
                    'designation' => $e->designation?->name,
                    'has_structure' => (bool) $structure,
                    'gross' => $structure ? $structure->grossEarnings() : 0,
                    'deductions' => $structure ? $structure->totalDeductions() : 0,
                    'net' => $structure ? $structure->grossEarnings() - $structure->totalDeductions() : 0,
                    'structure_id' => $structure?->id,
                ];
            });

        return response()->json(['data' => $employees]);
    }

    /** Get the active structure (with components) for an employee. */
    public function show(Employee $employee): JsonResponse
    {
        $structure = $employee->salaryStructures()
            ->where('is_active', true)
            ->with('components')
            ->orderByDesc('effective_from')
            ->first();

        return response()->json([
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => trim($employee->first_name.' '.($employee->last_name ?? '')),
            ],
            'structure' => $structure,
        ]);
    }

    /** Save a new salary revision. Earlier structures are kept for earlier months. */
    public function store(Request $request, Employee $employee): JsonResponse
    {
        $structure = $this->structures->create($employee, $this->validatePayload($request));

        return response()->json([
            'message' => 'Salary structure saved.',
            'structure' => $structure,
        ], 201);
    }

    /** Update an existing structure in place. */
    public function update(Request $request, SalaryStructure $salaryStructure): JsonResponse
    {
        $structure = $this->structures->update($salaryStructure, $this->validatePayload($request));

        return response()->json([
            'message' => 'Salary structure updated.',
            'structure' => $structure,
        ]);
    }

    public function destroy(SalaryStructure $salaryStructure): JsonResponse
    {
        $this->structures->delete($salaryStructure);

        return response()->json(['message' => 'Salary structure deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'effective_from' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'pf_applicable' => ['required', 'boolean'],
            'esi_applicable' => ['required', 'boolean'],
            'pt_applicable' => ['required', 'boolean'],
            'tds_amount' => ['required', 'numeric', 'min:0'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.category' => ['required', 'in:earning,deduction'],
            'components.*.name' => ['required', 'string', 'max:100'],
            'components.*.amount' => ['required', 'numeric', 'min:0'],
        ]);
    }
}
