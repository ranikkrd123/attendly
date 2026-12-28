<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SalaryStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalaryStructureController extends Controller
{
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

    /** Create / replace the active structure for an employee. */
    public function store(Request $request, Employee $employee): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $structure = DB::transaction(function () use ($employee, $validated) {
            // Deactivate any current active structures.
            $employee->salaryStructures()->where('is_active', true)->update(['is_active' => false]);

            $structure = $employee->salaryStructures()->create([
                'effective_from' => $validated['effective_from'],
                'is_active' => true,
                'remarks' => $validated['remarks'] ?? null,
                'pf_applicable' => $validated['pf_applicable'],
                'esi_applicable' => $validated['esi_applicable'],
                'pt_applicable' => $validated['pt_applicable'],
                'tds_amount' => $validated['tds_amount'],
            ]);

            $this->syncComponents($structure, $validated['components']);

            return $structure;
        });

        return response()->json([
            'message' => 'Salary structure saved.',
            'structure' => $structure->load('components'),
        ], 201);
    }

    /** Update an existing structure in place. */
    public function update(Request $request, SalaryStructure $salaryStructure): JsonResponse
    {
        $validated = $this->validatePayload($request);

        DB::transaction(function () use ($salaryStructure, $validated) {
            $salaryStructure->update([
                'effective_from' => $validated['effective_from'],
                'remarks' => $validated['remarks'] ?? null,
                'pf_applicable' => $validated['pf_applicable'],
                'esi_applicable' => $validated['esi_applicable'],
                'pt_applicable' => $validated['pt_applicable'],
                'tds_amount' => $validated['tds_amount'],
            ]);

            $salaryStructure->components()->delete();
            $this->syncComponents($salaryStructure, $validated['components']);
        });

        return response()->json([
            'message' => 'Salary structure updated.',
            'structure' => $salaryStructure->fresh('components'),
        ]);
    }

    public function destroy(SalaryStructure $salaryStructure): JsonResponse
    {
        $salaryStructure->delete();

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

    /**
     * @param  array<int, array<string, mixed>>  $components
     */
    private function syncComponents(SalaryStructure $structure, array $components): void
    {
        foreach (array_values($components) as $i => $component) {
            $structure->components()->create([
                'category' => $component['category'],
                'name' => $component['name'],
                'amount' => $component['amount'],
                'sort_order' => $i,
            ]);
        }
    }
}
