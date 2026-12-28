<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Imports\HolidaysImport;
use App\Models\Holiday;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class HolidayController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $holidays = Holiday::query()
            ->when($request->filled('year'), fn ($q) => $q->whereYear('date', $request->year))
            ->orderBy('date')
            ->get();

        return response()->json(['data' => $holidays]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'is_optional' => ['boolean'],
            'description' => ['nullable', 'string'],
        ]);

        $holiday = Holiday::create($validated);

        return response()->json(['message' => 'Holiday added successfully.', 'data' => $holiday], 201);
    }

    public function update(Request $request, Holiday $holiday): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'is_optional' => ['boolean'],
            'description' => ['nullable', 'string'],
        ]);

        $holiday->update($validated);

        return response()->json(['message' => 'Holiday updated successfully.', 'data' => $holiday->fresh()]);
    }

    public function destroy(Holiday $holiday): JsonResponse
    {
        $holiday->delete();

        return response()->json(['message' => 'Holiday deleted successfully.']);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $import = new HolidaysImport;
        Excel::import($import, $request->file('file'));

        return response()->json([
            'message' => "Imported {$import->imported} holidays. {$import->skipped} rows skipped.",
            'imported' => $import->imported,
            'skipped' => $import->skipped,
        ]);
    }
}
