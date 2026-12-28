<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = Notification::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $notifications,
            'unread_count' => $this->unread($request),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->unread($request)]);
    }

    /** Poll for new notifications since a given id (for live toast + sound). */
    public function poll(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $init = $request->boolean('init');
        $sinceId = (int) $request->input('since_id', 0);

        $latestId = (int) Notification::where('user_id', $userId)->max('id');

        if ($init) {
            return response()->json([
                'latest_id' => $latestId,
                'unread_count' => $this->unread($request),
                'new' => [],
            ]);
        }

        $new = Notification::where('user_id', $userId)
            ->where('id', '>', $sinceId)
            ->orderBy('id')
            ->limit(10)
            ->get();

        return response()->json([
            'latest_id' => $latestId,
            'unread_count' => $this->unread($request),
            'new' => $new,
        ]);
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);

        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['message' => 'Marked as read', 'unread_count' => $this->unread($request)]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        Notification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read', 'unread_count' => 0]);
    }

    private function unread(Request $request): int
    {
        return Notification::where('user_id', $request->user()->id)->whereNull('read_at')->count();
    }
}
