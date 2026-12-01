<?php

namespace Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\HR\Notifications\ApprovalChainPopupNotification;

class ApprovalPopupController extends Controller
{
    /**
     * Fetch unread approval chain popup notifications for the authenticated user.
     */
    public function unread(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['popups' => []]);
        }

        $notifications = $user->unreadNotifications()
            ->where('type', ApprovalChainPopupNotification::class)
            ->latest()
            ->take(10)
            ->get()
            ->map(fn ($n) => [
                'id'         => $n->id,
                'title'      => $n->data['title'] ?? __('Approval Notification'),
                'message'    => $n->data['message'] ?? '',
                'event'      => $n->data['event'] ?? 'info',
                'request_id' => $n->data['request_id'] ?? null,
                'created_at' => $n->created_at?->diffForHumans(),
            ]);

        return response()->json(['popups' => $notifications]);
    }

    /**
     * Mark a popup notification as read.
     */
    public function markRead(string $id): JsonResponse
    {
        $user = Auth::user();
        if ($user) {
            $user->unreadNotifications()->where('id', $id)->update(['read_at' => now()]);
        }

        return response()->json(['success' => true]);
    }
}
