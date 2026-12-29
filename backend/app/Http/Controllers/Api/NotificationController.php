<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * GET /api/notifications
     * Returns the authenticated user's notifications (unread first).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Notification::forUser($request->user()->id);
        if (! $request->boolean('history')) {
            $query->orderByRaw('read_at IS NULL DESC');
        }
        $query->latest('created_at')->orderByDesc('id');

        if ($request->boolean('unread_only')) {
            $query->unread();
        }

        return response()->json($query->paginate(30));
    }

    /**
     * GET /api/notifications/unread-count
     * Lightweight endpoint for the notification badge.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $count = Notification::forUser($request->user()->id)->unread()->count();

        return response()->json(['unread_count' => $count]);
    }

    /**
     * PATCH /api/notifications/{id}/read
     * Mark a single notification as read.
     */
    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        // Ownership check — users can only mark their own notifications
        if ($notification->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $notification->markAsRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    /**
     * POST /api/notifications/mark-all-read
     * Mark all unread notifications for the authenticated user as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        Notification::forUser($request->user()->id)
            ->unread()
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }
}
