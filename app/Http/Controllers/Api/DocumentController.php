<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    /** @return array<string, string> */
    private function categories(): array
    {
        return [
            'aadhaar_front' => 'Aadhaar (Front)',
            'aadhaar_back' => 'Aadhaar (Back)',
            'pan_front' => 'PAN (Front)',
            'pan_back' => 'PAN (Back)',
            'qualification' => 'Qualification',
            'profile_photo' => 'Profile Photo',
            'offer_letter' => 'Offer Letter',
            'appointment_letter' => 'Appointment Letter',
            'id_proof' => 'ID Proof',
            'address_proof' => 'Address Proof',
            'resume' => 'Resume / CV',
            'certificate' => 'Certificate',
            'experience_letter' => 'Experience Letter',
            'relieving_letter' => 'Relieving Letter',
            'contract' => 'Contract / Agreement',
            'other' => 'Other',
        ];
    }

    public function options(): JsonResponse
    {
        return response()->json([
            'categories' => collect($this->categories())->map(fn ($label, $value) => [
                'value' => $value,
                'label' => $label,
            ])->values(),
        ]);
    }

    public function stats(): JsonResponse
    {
        $today = BusinessTime::todayString();
        $soon = BusinessTime::today()->addDays(30)->toDateString();

        return response()->json([
            'total' => EmployeeDocument::count(),
            'employees_with_docs' => EmployeeDocument::distinct('employee_id')->count('employee_id'),
            'expiring_soon' => EmployeeDocument::whereNotNull('expiry_date')
                ->whereBetween('expiry_date', [$today, $soon])
                ->count(),
            'expired' => EmployeeDocument::whereNotNull('expiry_date')
                ->where('expiry_date', '<', $today)
                ->count(),
            'by_category' => EmployeeDocument::query()
                ->selectRaw('category, count(*) as count')
                ->groupBy('category')
                ->pluck('count', 'category'),
        ]);
    }

    public function myDocuments(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();

        if (! $employee) {
            return response()->json(['data' => []]);
        }

        $documents = EmployeeDocument::query()
            ->where('employee_id', $employee->id)
            ->where('visible_to_employee', true)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => $documents->map->toListArray(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = EmployeeDocument::query()
            ->with(['employee:id,employee_code,first_name,last_name', 'uploader:id,name']);

        $query->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->employee_id));
        $query->when($request->filled('category'), fn ($q) => $q->where('category', $request->category));

        if ($request->boolean('expiring_soon')) {
            $today = BusinessTime::todayString();
            $soon = BusinessTime::today()->addDays(30)->toDateString();
            $query->whereNotNull('expiry_date')->whereBetween('expiry_date', [$today, $soon]);
        }

        if ($request->boolean('expired')) {
            $query->whereNotNull('expiry_date')->where('expiry_date', '<', BusinessTime::todayString());
        }

        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('original_name', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhereHas('employee', function ($eq) use ($term) {
                        $eq->where('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('employee_code', 'like', $term);
                    });
            });
        }

        $paginated = $query
            ->orderByDesc('created_at')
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

    public function show(Request $request, EmployeeDocument $document): JsonResponse
    {
        if (! $this->canAccess($request, $document)) {
            return response()->json(['message' => 'Document not found.'], 404);
        }

        $document->load(['employee.department:id,name', 'employee.designation:id,name', 'uploader:id,name']);

        return response()->json(['data' => $document->toDetailArray()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateDocument($request);

        $file = $request->file('file');
        $path = $file->store('employee-documents');

        $document = EmployeeDocument::create([
            ...collect($validated)->except('file')->toArray(),
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);
        $this->audit->log('document.uploaded', $document, null, $document->only(['title', 'category', 'visible_to_employee']));

        $document->load(['employee:id,employee_code,first_name,last_name', 'uploader:id,name']);

        return response()->json([
            'message' => 'Document uploaded successfully.',
            'data' => $document->toListArray(),
        ], 201);
    }

    public function update(Request $request, EmployeeDocument $document): JsonResponse
    {
        $validated = $this->validateDocument($request, updating: true);

        if ($request->hasFile('file')) {
            Storage::disk('local')->delete($document->stored_path);
            $file = $request->file('file');
            $validated['original_name'] = $file->getClientOriginalName();
            $validated['stored_path'] = $file->store('employee-documents');
            $validated['mime_type'] = $file->getMimeType();
            $validated['size'] = $file->getSize();
        }

        $before = $document->attributesToArray();
        $document->update(collect($validated)->except('file')->toArray());
        $this->audit->logChanges('document.updated', $document, $before);
        $document->load(['employee:id,employee_code,first_name,last_name', 'uploader:id,name']);

        return response()->json([
            'message' => 'Document updated successfully.',
            'data' => $document->toListArray(),
        ]);
    }

    public function destroy(EmployeeDocument $document): JsonResponse
    {
        $this->audit->log('document.deleted', $document, $document->only(['title', 'category', 'original_name']));
        Storage::disk('local')->delete($document->stored_path);
        $document->delete();

        return response()->json(['message' => 'Document deleted successfully.']);
    }

    public function download(Request $request, EmployeeDocument $document): StreamedResponse|JsonResponse
    {
        if (! $this->canAccess($request, $document)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        if (! Storage::disk('local')->exists($document->stored_path)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        $this->audit->log('document.downloaded', $document);

        return Storage::disk('local')->download(
            $document->stored_path,
            $document->original_name,
            ['Content-Type' => $document->mime_type ?? 'application/octet-stream'],
        );
    }

    /** @return array<string, mixed> */
    private function validateDocument(Request $request, bool $updating = false): array
    {
        $rules = [
            'employee_id' => [$updating ? 'sometimes' : 'required', 'exists:employees,id'],
            'title' => [$updating ? 'sometimes' : 'required', 'string', 'max:255'],
            'category' => [$updating ? 'sometimes' : 'required', 'string', 'in:'.implode(',', array_keys($this->categories()))],
            'description' => ['nullable', 'string', 'max:2000'],
            'expiry_date' => ['nullable', 'date'],
            'visible_to_employee' => ['sometimes', 'boolean'],
            'file' => [$updating ? 'sometimes' : 'required', 'file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,gif,txt,csv'],
        ];

        $validated = $request->validate($rules);

        if (! isset($validated['visible_to_employee'])) {
            $validated['visible_to_employee'] = true;
        }

        return $validated;
    }

    private function canAccess(Request $request, EmployeeDocument $document): bool
    {
        if ($request->user()->isAdmin() && $request->user()->hasPermission('documents.view')) {
            return true;
        }

        if (! $document->visible_to_employee) {
            return false;
        }

        $employee = Employee::where('user_id', $request->user()->id)->first();

        return $employee && $employee->id === $document->employee_id;
    }
}
