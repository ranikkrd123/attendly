<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AssetController extends Controller
{
    public function options(): JsonResponse
    {
        return response()->json([
            'categories' => $this->categories(),
            'statuses' => ['available', 'assigned', 'maintenance', 'retired'],
        ]);
    }

    public function stats(): JsonResponse
    {
        return response()->json([
            'total' => Asset::count(),
            'available' => Asset::where('status', 'available')->count(),
            'assigned' => Asset::where('status', 'assigned')->count(),
            'maintenance' => Asset::where('status', 'maintenance')->count(),
            'retired' => Asset::where('status', 'retired')->count(),
            'total_value' => (float) Asset::whereNotIn('status', ['retired'])->sum('purchase_cost'),
        ]);
    }

    public function myAssets(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();

        if (! $employee) {
            return response()->json(['data' => []]);
        }

        $assignments = AssetAssignment::query()
            ->where('employee_id', $employee->id)
            ->whereNull('returned_at')
            ->with(['asset'])
            ->orderByDesc('assigned_at')
            ->get();

        return response()->json([
            'data' => $assignments->map(fn (AssetAssignment $a) => [
                'assignment_id' => $a->id,
                'assigned_at' => $a->assigned_at?->toIso8601String(),
                'assign_notes' => $a->assign_notes,
                ...$a->asset->toListArray(),
            ]),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Asset::query()
            ->with(['activeAssignment.employee:id,employee_code,first_name,last_name']);

        $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));
        $query->when($request->filled('category'), fn ($q) => $q->where('category', $request->category));

        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('asset_tag', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('brand', 'like', $term)
                    ->orWhere('model', 'like', $term)
                    ->orWhere('serial_number', 'like', $term);
            });
        }

        $paginated = $query
            ->orderBy('asset_tag')
            ->paginate((int) $request->input('per_page', 10));

        return response()->json([
            'data' => $paginated->getCollection()->map->toListArray(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'from' => $paginated->firstItem(),
            'to' => $paginated->lastItem(),
            'total' => $paginated->total(),
        ]);
    }

    public function show(Asset $asset): JsonResponse
    {
        $asset->load([
            'assignments.employee:id,employee_code,first_name,last_name',
            'assignments.assignedByUser:id,name',
            'activeAssignment.employee:id,employee_code,first_name,last_name',
        ]);

        return response()->json(['data' => $asset->toDetailArray()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateAsset($request);
        $asset = Asset::create($validated);

        return response()->json([
            'message' => 'Asset created successfully.',
            'data' => $asset->toListArray(),
        ], 201);
    }

    public function update(Request $request, Asset $asset): JsonResponse
    {
        if ($asset->status === 'assigned' && $request->input('status') !== 'assigned') {
            return response()->json([
                'message' => 'Return the asset before changing status from assigned.',
            ], 422);
        }

        $validated = $this->validateAsset($request, $asset);
        $asset->update($validated);

        return response()->json([
            'message' => 'Asset updated successfully.',
            'data' => $asset->fresh(['activeAssignment.employee:id,employee_code,first_name,last_name'])->toListArray(),
        ]);
    }

    public function destroy(Asset $asset): JsonResponse
    {
        if ($asset->status === 'assigned') {
            return response()->json(['message' => 'Return the asset before deleting.'], 422);
        }

        $asset->delete();

        return response()->json(['message' => 'Asset deleted successfully.']);
    }

    public function assign(Request $request, Asset $asset): JsonResponse
    {
        if ($asset->status !== 'available') {
            return response()->json(['message' => 'Only available assets can be assigned.'], 422);
        }

        $validated = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'assign_notes' => ['nullable', 'string', 'max:1000'],
            'assigned_at' => ['nullable', 'date'],
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);

        if ($employee->status !== 'active') {
            return response()->json(['message' => 'Asset can only be assigned to active employees.'], 422);
        }

        DB::transaction(function () use ($asset, $validated, $request) {
            AssetAssignment::create([
                'asset_id' => $asset->id,
                'employee_id' => $validated['employee_id'],
                'assigned_by' => $request->user()->id,
                'assigned_at' => $validated['assigned_at'] ?? now(),
                'assign_notes' => $validated['assign_notes'] ?? null,
            ]);

            $asset->update(['status' => 'assigned']);
        });

        $asset->load(['activeAssignment.employee:id,employee_code,first_name,last_name']);

        return response()->json([
            'message' => 'Asset assigned successfully.',
            'data' => $asset->fresh(['activeAssignment.employee:id,employee_code,first_name,last_name'])->toListArray(),
        ]);
    }

    public function returnAsset(Request $request, Asset $asset): JsonResponse
    {
        if ($asset->status !== 'assigned') {
            return response()->json(['message' => 'This asset is not currently assigned.'], 422);
        }

        $assignment = $asset->activeAssignment;

        if (! $assignment) {
            return response()->json(['message' => 'No active assignment found.'], 422);
        }

        $validated = $request->validate([
            'return_notes' => ['nullable', 'string', 'max:1000'],
            'returned_at' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($assignment, $asset, $validated) {
            $assignment->update([
                'returned_at' => $validated['returned_at'] ?? now(),
                'return_notes' => $validated['return_notes'] ?? null,
            ]);

            $asset->update(['status' => 'available']);
        });

        return response()->json([
            'message' => 'Asset returned successfully.',
            'data' => $asset->fresh()->toListArray(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validateAsset(Request $request, ?Asset $asset = null): array
    {
        return $request->validate([
            'asset_tag' => [
                'required', 'string', 'max:50',
                Rule::unique('assets', 'asset_tag')->ignore($asset?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_column($this->categories(), 'value'))],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_cost' => ['nullable', 'numeric', 'min:0'],
            'warranty_expires' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['available', 'assigned', 'maintenance', 'retired'])],
            'notes' => ['nullable', 'string'],
        ]);
    }

    /** @return array<int, array{value: string, label: string}> */
    private function categories(): array
    {
        return [
            ['value' => 'laptop', 'label' => 'Laptop'],
            ['value' => 'desktop', 'label' => 'Desktop'],
            ['value' => 'monitor', 'label' => 'Monitor'],
            ['value' => 'mobile', 'label' => 'Mobile Phone'],
            ['value' => 'tablet', 'label' => 'Tablet'],
            ['value' => 'accessory', 'label' => 'Accessory'],
            ['value' => 'furniture', 'label' => 'Furniture'],
            ['value' => 'vehicle', 'label' => 'Vehicle'],
            ['value' => 'other', 'label' => 'Other'],
        ];
    }
}
