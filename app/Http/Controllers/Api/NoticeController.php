<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\NoticeAttachment;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NoticeController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}
    public function options(): JsonResponse
    {
        return response()->json([
            'policy_categories' => [
                ['value' => 'general', 'label' => 'General'],
                ['value' => 'hr', 'label' => 'HR & People'],
                ['value' => 'leave', 'label' => 'Leave & Attendance'],
                ['value' => 'conduct', 'label' => 'Code of Conduct'],
                ['value' => 'it', 'label' => 'IT & Security'],
                ['value' => 'safety', 'label' => 'Health & Safety'],
                ['value' => 'finance', 'label' => 'Finance & Expenses'],
            ],
        ]);
    }

    public function stats(): JsonResponse
    {
        $today = BusinessTime::todayString();

        return response()->json([
            'policies' => [
                'total' => Notice::ofType('policy')->count(),
                'published' => Notice::ofType('policy')->where('status', 'published')->count(),
                'pinned' => Notice::ofType('policy')->where('is_pinned', true)->where('status', 'published')->count(),
            ],
            'events' => [
                'total' => Notice::ofType('event')->count(),
                'published' => Notice::ofType('event')->where('status', 'published')->count(),
                'upcoming' => Notice::ofType('event')->published()
                    ->whereDate('event_date', '>=', $today)
                    ->count(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $isAdmin = $this->canManage($request);

        $query = Notice::query()
            ->with('author:id,name')
            ->withCount('attachments');

        if ($request->filled('type')) {
            $query->ofType($request->type);
        }

        if (! $isAdmin) {
            $query->published();
        } else {
            $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));
        }

        $query->when($request->filled('category'), fn ($q) => $q->where('category', $request->category));

        if ($request->boolean('upcoming_events')) {
            $query->ofType('event')->whereDate('event_date', '>=', BusinessTime::todayString());
        }

        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('body', 'like', $term)
                    ->orWhere('location', 'like', $term);
            });
        }

        $orderColumn = $request->input('type') === 'event' ? 'event_date' : 'published_at';

        $paginated = $query
            ->orderByDesc('is_pinned')
            ->orderByDesc($orderColumn)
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

    public function show(Request $request, Notice $notice): JsonResponse
    {
        if (! $this->canManage($request) && ! $this->isVisibleToEmployee($notice)) {
            return response()->json(['message' => 'Notice not found.'], 404);
        }

        $notice->load(['author:id,name', 'attachments']);

        return response()->json(['data' => $notice->toDetailArray()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateNotice($request);

        if (($validated['status'] ?? 'draft') === 'published' && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $validated['created_by'] = $request->user()->id;

        $notice = Notice::create($validated);
        $this->storeAttachments($request, $notice);

        $notice->load(['author:id,name', 'attachments']);

        $this->notifyIfPublished($notice, null, $request->user()->id);

        return response()->json([
            'message' => ucfirst($notice->type).' created successfully.',
            'data' => $notice->toDetailArray(),
        ], 201);
    }

    public function update(Request $request, Notice $notice): JsonResponse
    {
        $validated = $this->validateNotice($request, updating: true);
        $previousStatus = $notice->status;

        if (($validated['status'] ?? $notice->status) === 'published'
            && ! $notice->published_at
            && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $notice->update($validated);
        $this->storeAttachments($request, $notice);

        $notice->load(['author:id,name', 'attachments']);

        $this->notifyIfPublished($notice->fresh(), $previousStatus, $request->user()->id);

        return response()->json([
            'message' => ucfirst($notice->type).' updated successfully.',
            'data' => $notice->fresh(['author:id,name', 'attachments'])->toDetailArray(),
        ]);
    }

    public function destroy(Notice $notice): JsonResponse
    {
        foreach ($notice->attachments as $attachment) {
            Storage::disk('local')->delete($attachment->stored_path);
        }

        $notice->delete();

        return response()->json(['message' => ucfirst($notice->type).' deleted successfully.']);
    }

    public function destroyAttachment(Notice $notice, NoticeAttachment $attachment): JsonResponse
    {
        if ($attachment->notice_id !== $notice->id) {
            return response()->json(['message' => 'Attachment not found.'], 404);
        }

        Storage::disk('local')->delete($attachment->stored_path);
        $attachment->delete();

        return response()->json(['message' => 'Attachment removed successfully.']);
    }

    public function downloadAttachment(Request $request, NoticeAttachment $attachment): StreamedResponse|JsonResponse
    {
        $notice = $attachment->notice;

        if (! $this->canManage($request) && ! $this->isVisibleToEmployee($notice)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        if (! Storage::disk('local')->exists($attachment->stored_path)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        return Storage::disk('local')->download(
            $attachment->stored_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream'],
        );
    }

    /** @return array<string, mixed> */
    private function validateNotice(Request $request, bool $updating = false): array
    {
        $validated = $request->validate([
            'type' => [$updating ? 'sometimes' : 'required', 'in:policy,event'],
            'title' => [$updating ? 'sometimes' : 'required', 'string', 'max:255'],
            'body' => [$updating ? 'sometimes' : 'required', 'string'],
            'category' => ['nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'is_pinned' => ['sometimes', 'boolean'],
            'effective_date' => ['nullable', 'date'],
            'event_date' => ['nullable', 'required_if:type,event', 'date'],
            'event_end_date' => ['nullable', 'date', 'after_or_equal:event_date'],
            'location' => ['nullable', 'string', 'max:255'],
            'published_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,gif,txt,csv'],
            'remove_attachment_ids' => ['nullable', 'array'],
            'remove_attachment_ids.*' => ['integer', 'exists:notice_attachments,id'],
        ]);

        $type = $validated['type'] ?? $request->route('notice')?->type;

        if ($type === 'policy' && ! $updating && empty($validated['category'])) {
            $validated['category'] = 'general';
        }

        return $validated;
    }

    private function storeAttachments(Request $request, Notice $notice): void
    {
        if ($request->filled('remove_attachment_ids')) {
            $toRemove = NoticeAttachment::where('notice_id', $notice->id)
                ->whereIn('id', $request->input('remove_attachment_ids'))
                ->get();

            foreach ($toRemove as $attachment) {
                Storage::disk('local')->delete($attachment->stored_path);
                $attachment->delete();
            }
        }

        if (! $request->hasFile('attachments')) {
            return;
        }

        foreach ($request->file('attachments') as $file) {
            $path = $file->store('notice-attachments');

            $notice->attachments()->create([
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }
    }

    private function isVisibleToEmployee(Notice $notice): bool
    {
        if ($notice->status !== 'published') {
            return false;
        }

        if ($notice->published_at && $notice->published_at->isFuture()) {
            return false;
        }

        if ($notice->expires_at && $notice->expires_at->lt(BusinessTime::today())) {
            return false;
        }

        return true;
    }

    private function notifyIfPublished(Notice $notice, ?string $previousStatus, int $actorId): void
    {
        if (! $this->isVisibleToEmployee($notice)) {
            return;
        }

        if ($notice->type === 'event') {
            $title = $previousStatus === 'published' ? 'Company event updated' : 'New company event';
            $body = $notice->title;
            if ($notice->event_date) {
                $body .= ' · '.$notice->event_date->format('d M Y');
            }
            if ($notice->location) {
                $body .= ' · '.$notice->location;
            }
        } else {
            $title = $previousStatus === 'published' ? 'Company policy updated' : 'New company policy';
            $body = $notice->title;
        }

        if ($notice->is_pinned) {
            $title = '📌 '.$title;
        }

        $this->notifications->notifyAllUsers(
            $title,
            $body,
            '/notice-board',
            'notice',
            $actorId,
        );
    }

    /** Drafts, expired items and view counts are only for people who manage them. */
    private function canManage(Request $request): bool
    {
        $user = $request->user();

        return $user->hasPermission('notice_board.create') || $user->hasPermission('notice_board.edit');
    }
}
