<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;

class NotificationService
{
    /**
     * Create a notification for a single user.
     */
    public function notify(int $userId, string $title, ?string $body = null, ?string $link = null, string $type = 'info'): Notification
    {
        return Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link' => $link,
        ]);
    }

    /**
     * Notify active users with an admin-level role, or only those who also hold a permission.
     */
    public function notifyAdmins(string $title, ?string $body = null, ?string $link = null, string $type = 'info', ?string $permission = null): void
    {
        $adminIds = User::query()
            ->where('is_active', true)
            ->whereHas('roleModel', fn ($r) => $r->where('access_level', 'admin')->where('is_active', true))
            ->with('roleModel.permissions')
            ->get()
            ->filter(fn (User $user) => $permission === null || $user->hasPermission($permission))
            ->pluck('id');

        foreach ($adminIds as $id) {
            $this->notify($id, $title, $body, $link, $type);
        }
    }
}
