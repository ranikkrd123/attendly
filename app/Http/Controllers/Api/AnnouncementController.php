<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AnnouncementAttachment;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnouncementController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}
    public function stats(): JsonResponse
    {
        $today = BusinessTime::todayString();

        return response()->json([
            'total' => Announcement::count(),
            'published' => Announcement::where('status', 'published')->count(),
            'draft' => Announcement::where('status', 'draft')->count(),
            'archived' => Announcement::where('status', 'archived')->count(),
            'expiring_soon' => Announcement::where('status', 'published')
                ->whereNotNull('expires_at')
                ->whereBetween('expires_at', [$today, BusinessTime::today()->addDays(7)->toDateString()])
                ->count(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $isAdmin = $this->canManage($request);

        $query = Announcement::query()
            ->with('author:id,name')
            ->withCount('attachments');

        if (! $isAdmin) {
            $query->published();
        } else {
            $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->status));
        }

        $query->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->priority));

        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('body', 'like', $term);
            });
        }

        $paginated = $query
            ->orderByDesc('published_at')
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

    public function show(Request $request, Announcement $announcement): JsonResponse
    {
        if (! $this->canManage($request) && ! $this->isVisibleToEmployee($announcement)) {
            return response()->json(['message' => 'Announcement not found.'], 404);
        }

        $announcement->load(['author:id,name', 'attachments']);

        return response()->json(['data' => $announcement->toDetailArray()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateAnnouncement($request);

        if (($validated['status'] ?? 'draft') === 'published' && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $validated['created_by'] = $request->user()->id;

        $announcement = Announcement::create($validated);
        $this->storeAttachments($request, $announcement);

        $announcement->load(['author:id,name', 'attachments']);

        $this->notifyIfPublished($announcement, null, $request->user()->id);

        return response()->json([
            'message' => 'Announcement created successfully.',
            'data' => $announcement->toDetailArray(),
        ], 201);
    }

    public function update(Request $request, Announcement $announcement): JsonResponse
    {
        $validated = $this->validateAnnouncement($request, updating: true);
        $previousStatus = $announcement->status;

        if (($validated['status'] ?? $announcement->status) === 'published'
            && ! $announcement->published_at
            && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $announcement->update($validated);
        $this->storeAttachments($request, $announcement);

        $announcement->load(['author:id,name', 'attachments']);

        $this->notifyIfPublished($announcement, $previousStatus, $request->user()->id);

        return response()->json([
            'message' => 'Announcement updated successfully.',
            'data' => $announcement->fresh(['author:id,name', 'attachments'])->toDetailArray(),
        ]);
    }

    public function destroy(Announcement $announcement): JsonResponse
    {
        foreach ($announcement->attachments as $attachment) {
            Storage::disk('local')->delete($attachment->stored_path);
        }

        $announcement->delete();

        return response()->json(['message' => 'Announcement deleted successfully.']);
    }

    public function destroyAttachment(Announcement $announcement, AnnouncementAttachment $attachment): JsonResponse
    {
        if ($attachment->announcement_id !== $announcement->id) {
            return response()->json(['message' => 'Attachment not found.'], 404);
        }

        Storage::disk('local')->delete($attachment->stored_path);
        $attachment->delete();

        return response()->json(['message' => 'Attachment removed successfully.']);
    }

    public function downloadAttachment(Request $request, AnnouncementAttachment $attachment): StreamedResponse|JsonResponse
    {
        $announcement = $attachment->announcement;

        if (! $this->canManage($request) && ! $this->isVisibleToEmployee($announcement)) {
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
    private function validateAnnouncement(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'title' => [$updating ? 'sometimes' : 'required', 'string', 'max:255'],
            'body' => [$updating ? 'sometimes' : 'required', 'string'],
            'priority' => ['sometimes', 'in:normal,important,urgent'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'published_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,gif,txt,csv'],
            'remove_attachment_ids' => ['nullable', 'array'],
            'remove_attachment_ids.*' => ['integer', 'exists:announcement_attachments,id'],
        ]);
    }

    private function storeAttachments(Request $request, Announcement $announcement): void
    {
        if ($request->filled('remove_attachment_ids')) {
            $toRemove = AnnouncementAttachment::where('announcement_id', $announcement->id)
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
            $path = $file->store('announcement-attachments');

            $announcement->attachments()->create([
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }
    }

    private function isVisibleToEmployee(Announcement $announcement): bool
    {
        if ($announcement->status !== 'published') {
            return false;
        }

        if ($announcement->published_at && $announcement->published_at->isFuture()) {
            return false;
        }

        if ($announcement->expires_at && $announcement->expires_at->lt(BusinessTime::today())) {
            return false;
        }

        return true;
    }

    private function notifyIfPublished(Announcement $announcement, ?string $previousStatus, int $actorId): void
    {
        if (! $this->isVisibleToEmployee($announcement)) {
            return;
        }

        $priority = $announcement->priority;
        $type = $priority === 'urgent' ? 'warning' : 'announcement';
        $title = $previousStatus === 'published'
            ? 'Announcement updated'
            : 'New announcement';

        if ($priority === 'urgent') {
            $title = $previousStatus === 'published' ? 'Urgent announcement updated' : 'Urgent announcement';
        } elseif ($priority === 'important') {
            $title = $previousStatus === 'published' ? 'Important announcement updated' : 'Important announcement';
        }

        $this->notifications->notifyAllUsers(
            $title,
            $announcement->title,
            '/announcements',
            $type,
            $actorId,
        );
    }

    /** Drafts, expired items and view counts are only for people who manage them. */
    private function canManage(Request $request): bool
    {
        $user = $request->user();

        return $user->hasPermission('announcements.create') || $user->hasPermission('announcements.edit');
    }
}
