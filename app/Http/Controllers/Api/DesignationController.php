<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Designation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DesignationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $designations = Designation::query()
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->search.'%'))
            ->withCount('employees')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $designations]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:designations,name'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $designation = Designation::create($validated);

        return response()->json([
            'message' => 'Designation created successfully.',
            'data' => $designation,
        ], 201);
    }

    public function show(Designation $designation): JsonResponse
    {
        $designation->loadCount('employees');

        return response()->json(['data' => $designation]);
    }

    public function update(Request $request, Designation $designation): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:designations,name,'.$designation->id],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $designation->update($validated);

        return response()->json([
            'message' => 'Designation updated successfully.',
            'data' => $designation->fresh(),
        ]);
    }

    public function destroy(Designation $designation): JsonResponse
    {
        if ($designation->employees()->exists()) {
            return response()->json([
                'message' => 'Cannot delete designation with assigned employees.',
            ], 422);
        }

        $designation->delete();

        return response()->json(['message' => 'Designation deleted successfully.']);
    }
}
