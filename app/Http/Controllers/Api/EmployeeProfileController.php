<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\EmployeeProfileService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeProfileController extends Controller
{
    public function __construct(
        private readonly EmployeeProfileService $profiles,
        private readonly NotificationService $notifications,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee($request);

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        $employee->load(['department:id,name', 'designation:id,name']);

        $this->profiles->maybeRemindIncompleteProfile($employee, $this->notifications);

        return response()->json([
            'data' => $this->withDetails($employee, $this->profiles->buildProfile($employee->fresh(['documents', 'department', 'designation']))),
            'document_slots' => collect(config('employee_profile.document_slots', []))
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])
                ->values(),
        ]);
    }

    public function updateContact(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee($request);

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'whatsapp_phone' => ['required', 'string', 'max:20'],
        ]);

        $employee->update($validated);

        return response()->json([
            'message' => 'Contact details saved.',
            'data' => $this->finishProfileUpdate($employee->fresh(['documents', 'department', 'designation'])),
        ]);
    }

    public function uploadDocument(Request $request, string $category): JsonResponse
    {
        $employee = $this->currentEmployee($request);

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        if (! $this->profiles->isOnboardingCategory($category)) {
            return response()->json(['message' => 'Invalid document type.'], 422);
        }

        $isPhoto = $category === 'profile_photo';
        $mimes = $isPhoto ? 'png,jpg,jpeg' : 'pdf,png,jpg,jpeg';
        $maxKb = $isPhoto ? 2048 : 10240;

        $request->validate([
            'file' => ['required', 'file', "max:{$maxKb}", "mimes:{$mimes}"],
        ]);

        $file = $request->file('file');
        $path = $file->store('employee-documents');

        $this->profiles->syncDocumentSlot(
            $employee,
            $category,
            $file->getClientOriginalName(),
            $path,
            $file->getMimeType(),
            (int) $file->getSize(),
            $request->user()->id,
        );

        $profile = $this->finishProfileUpdate($employee->fresh(['documents', 'department', 'designation']));

        return response()->json([
            'message' => 'Document uploaded successfully.',
            'data' => $profile,
        ]);
    }

    public function adminShow(Employee $employee): JsonResponse
    {
        $employee->load(['department:id,name', 'designation:id,name', 'documents']);

        return response()->json([
            'data' => $this->profiles->buildProfile($employee),
        ]);
    }

    public function downloadOwnDocument(Request $request, string $category): StreamedResponse|JsonResponse
    {
        $employee = $this->currentEmployee($request);

        if (! $employee) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $document = EmployeeDocument::where('employee_id', $employee->id)
            ->where('category', $category)
            ->first();

        if (! $document || ! Storage::disk('local')->exists($document->stored_path)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        return Storage::disk('local')->download(
            $document->stored_path,
            $document->original_name,
            ['Content-Type' => $document->mime_type ?? 'application/octet-stream'],
        );
    }

    public function profilePhoto(Employee $employee): StreamedResponse|JsonResponse
    {
        if ($employee->status !== 'active') {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $document = EmployeeDocument::where('employee_id', $employee->id)
            ->where('category', 'profile_photo')
            ->first();

        if (! $document || ! Storage::disk('local')->exists($document->stored_path)) {
            return response()->json(['message' => 'Profile photo not found.'], 404);
        }

        return Storage::disk('local')->response(
            $document->stored_path,
            $document->original_name,
            ['Content-Type' => $document->mime_type ?? 'image/jpeg'],
        );
    }

    /** @return array<string, mixed> */
    private function finishProfileUpdate(Employee $employee): array
    {
        $employee->loadMissing(['documents', 'department', 'designation']);
        $wasComplete = (bool) $employee->profile_completed_at;
        $profile = $this->profiles->buildProfile($employee);

        if (! $wasComplete && $profile['is_complete']) {
            $this->profiles->notifyProfileCompleted($employee, $profile, $this->notifications);
        }

        return $this->withDetails($employee, $profile);
    }

    /** Read-only facts the employee may see about themselves. HR keeps them up to date. */
    private function withDetails(Employee $employee, array $profile): array
    {
        $employee->loadMissing(['shift:id,name,start_time,end_time', 'manager:id,first_name,last_name']);

        return [...$profile, 'details' => [
            'date_of_birth' => $employee->date_of_birth?->format('Y-m-d'),
            'joining_date' => $employee->joining_date?->format('Y-m-d'),
            'employment_type' => $employee->employment_type,
            'shift' => $employee->shift?->only(['name', 'start_time', 'end_time']),
            'manager' => $employee->manager?->full_name,
        ]];
    }

    private function currentEmployee(Request $request): ?Employee
    {
        return Employee::where('user_id', $request->user()->id)->first();
    }
}
