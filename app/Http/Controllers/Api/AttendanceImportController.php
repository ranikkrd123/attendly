<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceImport;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Services\AttendanceService;
use App\Services\AuditService;
use App\Services\DatParserService;
use App\Services\PeriodLockService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AttendanceImportController extends Controller
{
    public function __construct(
        private readonly DatParserService $parser,
        private readonly AttendanceService $attendance,
        private readonly PeriodLockService $periods,
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $imports = AttendanceImport::with('importedBy:id,name')
            ->latest()
            ->limit(20)
            ->get();

        return response()->json(['data' => $imports]);
    }

    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $contents = file_get_contents($file->getRealPath());
        $parsed = $this->parser->parse($contents);
        $rows = collect($parsed['rows']);

        if ($rows->isEmpty()) {
            return response()->json([
                'message' => 'No valid attendance records found in the file.',
            ], 422);
        }

        $machineIds = $rows->pluck('machine_user_id')->unique()->values();
        $employees = Employee::whereIn('employee_code', $machineIds)
            ->get(['id', 'employee_code', 'first_name', 'last_name'])
            ->keyBy('employee_code');

        $matchedIds = $machineIds->filter(fn ($id) => $employees->has($id))->values();
        $unmatchedIds = $machineIds->reject(fn ($id) => $employees->has($id))->values();

        // Count duplicates that already exist in DB (would be skipped on re-import).
        $existingCount = 0;
        foreach ($rows->groupBy('machine_user_id') as $code => $group) {
            $employee = $employees->get($code);
            if (! $employee) {
                continue;
            }
            $datetimes = $group->pluck('punch_datetime')->all();
            $existingCount += AttendancePunch::counted()->notFromPhone()->where('employee_id', $employee->id)
                ->whereIn('punch_datetime', $datetimes)
                ->count();
        }

        $dates = $rows->pluck('date')->unique()->sort()->values();
        $storedPath = $file->store('attendance-imports');

        $import = AttendanceImport::create([
            'filename' => $file->getClientOriginalName(),
            'device_serial' => $this->parser->deviceSerialFromFilename($file->getClientOriginalName()),
            'total_records' => $rows->count(),
            'imported_records' => 0,
            'skipped_records' => 0,
            'duplicate_records' => $existingCount,
            'status' => 'preview',
            'preview_data' => [
                'stored_path' => $storedPath,
                'invalid_lines' => count($parsed['invalid_lines']),
                'unmatched_machine_ids' => $unmatchedIds->all(),
            ],
            'imported_by' => $request->user()->id,
        ]);

        return response()->json([
            'import_id' => $import->id,
            'preview' => [
                'filename' => $import->filename,
                'device_serial' => $import->device_serial,
                'total_records' => $rows->count(),
                'matched_employees' => $matchedIds->count(),
                'unmatched_machine_ids' => $unmatchedIds->all(),
                'unmatched_records' => $rows->whereIn('machine_user_id', $unmatchedIds->all())->count(),
                'already_imported' => $existingCount,
                'invalid_lines' => count($parsed['invalid_lines']),
                'date_from' => $dates->first(),
                'date_to' => $dates->last(),
                'matched_summary' => $matchedIds->map(function ($code) use ($employees, $rows) {
                    $emp = $employees->get($code);

                    return [
                        'employee_code' => $code,
                        'name' => trim($emp->first_name.' '.($emp->last_name ?? '')),
                        'punches' => $rows->where('machine_user_id', $code)->count(),
                    ];
                })->values(),
            ],
        ]);
    }

    public function confirm(Request $request, AttendanceImport $import): JsonResponse
    {
        if ($import->status !== 'preview') {
            return response()->json(['message' => 'This import has already been processed.'], 422);
        }

        $storedPath = $import->preview_data['stored_path'] ?? null;

        if (! $storedPath || ! Storage::exists($storedPath)) {
            return response()->json(['message' => 'Uploaded file is no longer available. Please re-upload.'], 422);
        }

        $parsed = $this->parser->parse(Storage::get($storedPath));
        $rows = collect($parsed['rows']);

        $machineIds = $rows->pluck('machine_user_id')->unique()->values();
        $employees = Employee::whereIn('employee_code', $machineIds)->get()->keyBy('employee_code');

        $imported = 0;
        $skipped = 0;
        $duplicates = 0;
        $lockedPeriod = 0;
        $affected = [];

        DB::transaction(function () use ($rows, $employees, $import, &$imported, &$skipped, &$duplicates, &$lockedPeriod, &$affected) {
            // Take the row again under a lock, so a double click cannot import twice.
            $import = AttendanceImport::lockForUpdate()->findOrFail($import->id);
            abort_if($import->status !== 'preview', 422, 'This import has already been processed.');

            // Machine files usually hold the full history. Rows in months with locked
            // payroll are skipped and counted, not refused, so the rest still imports.
            $locked = $this->periods->lockedMonths();
            $open = [];

            foreach ($rows->groupBy('machine_user_id') as $code => $group) {
                $employee = $employees->get($code);

                if (! $employee) {
                    $skipped += $group->count();

                    continue;
                }

                $deduped = $this->attendance->dedupeRows($group);
                $duplicates += ($group->count() - $deduped->count());

                foreach ($deduped as $row) {
                    $exists = AttendancePunch::counted()->notFromPhone()->where('employee_id', $employee->id)
                        ->where('punch_datetime', $row['punch_datetime'])
                        ->exists();

                    if ($exists) {
                        $duplicates++;

                        continue;
                    }

                    $month = substr($row['date'], 0, 7);

                    if (isset($locked[$month])) {
                        $lockedPeriod++;

                        continue;
                    }

                    if (! isset($open[$month])) {
                        $this->periods->assertOpen([$row['date']]);
                        $open[$month] = true;
                    }

                    AttendancePunch::create([
                        'employee_id' => $employee->id,
                        'machine_user_id' => $code,
                        'punch_datetime' => $row['punch_datetime'],
                        'verify_type' => $row['verify_type'],
                        'work_code' => $row['work_code'],
                        'device_sensor' => $row['device_sensor'],
                        'device_serial' => $import->device_serial,
                        'import_batch_id' => $import->id,
                        'source' => 'import',
                    ]);

                    $imported++;
                    $affected[$employee->id][$row['date']] = true;
                }
            }

            foreach ($affected as $employeeId => $dates) {
                foreach (array_keys($dates) as $date) {
                    $this->attendance->rebuildDaily($employeeId, $date, $import->id);
                }
            }

            $import->update([
                'imported_records' => $imported,
                'skipped_records' => $skipped + $lockedPeriod,
                'duplicate_records' => $duplicates,
                'status' => 'completed',
            ]);

            $this->audit->log('attendance.imported', $import, null, [
                'filename' => $import->filename, 'imported' => $imported, 'skipped' => $skipped,
                'duplicates' => $duplicates, 'locked_period' => $lockedPeriod,
            ]);
        });

        return response()->json([
            'message' => $lockedPeriod > 0
                ? "Attendance imported. {$lockedPeriod} punch(es) in months with locked payroll were skipped."
                : 'Attendance imported successfully.',
            'summary' => [
                'imported' => $imported,
                'skipped_unmatched' => $skipped,
                'duplicates' => $duplicates,
                'skipped_locked' => $lockedPeriod,
            ],
        ]);
    }
}
