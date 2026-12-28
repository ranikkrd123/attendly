<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Imports\HolidaysImport;
use App\Models\Holiday;
use App\Services\AuditService;
use App\Services\PeriodLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class HolidayController extends Controller
{
    public function __construct(
        private readonly PeriodLockService $periods,
        private readonly AuditService $audit,
    ) {}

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

        $holiday = DB::transaction(function () use ($validated) {
            $this->periods->assertOpen([$validated['date']]);
            $holiday = Holiday::create($validated);
            $this->audit->log('holiday.created', $holiday, null, $holiday->attributesToArray());

            return $holiday;
        });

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

        DB::transaction(function () use ($holiday, $validated) {
            $this->periods->assertOpen([$holiday->date, $validated['date']]);
            $before = $holiday->attributesToArray();
            $holiday->update($validated);
            $this->audit->logChanges('holiday.updated', $holiday, $before);
        });

        return response()->json(['message' => 'Holiday updated successfully.', 'data' => $holiday->fresh()]);
    }

    public function destroy(Holiday $holiday): JsonResponse
    {
        DB::transaction(function () use ($holiday) {
            $this->periods->assertOpen([$holiday->date]);
            $this->audit->log('holiday.deleted', $holiday, $holiday->attributesToArray());
            $holiday->delete();
        });

        return response()->json(['message' => 'Holiday deleted successfully.']);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $import = new HolidaysImport($this->periods->lockedMonths());
        DB::transaction(function () use ($import, $request) {
            Excel::import($import, $request->file('file'));
            $this->audit->log('holiday.imported', null, null, ['imported' => $import->imported, 'skipped' => $import->skipped]);
        });

        return response()->json([
            'message' => "Imported {$import->imported} holidays. {$import->skipped} rows skipped.",
            'imported' => $import->imported,
            'skipped' => $import->skipped,
        ]);
    }
}
