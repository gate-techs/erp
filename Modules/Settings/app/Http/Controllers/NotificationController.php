<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Settings\Enums\NotificationAudience;
use Modules\Settings\Enums\NotificationType;
use Modules\Settings\Services\Contracts\NotificationServiceInterface;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationServiceInterface $service) {}

    public function index(): View
    {
        $notifications = $this->service->getUserNotifications((int) auth()->id());

        return view('settings::notifications.index', compact('notifications'));
    }

    public function latest(): JsonResponse
    {
        return response()->json($this->service->getBellData((int) auth()->id()));
    }

    public function markAsRead(string $id): JsonResponse
    {
        $this->service->markAsRead((int) auth()->id(), $id);

        return response()->json(['success' => true]);
    }

    public function markAllAsRead(): JsonResponse
    {
        $this->service->markAsRead((int) auth()->id());

        return response()->json(['success' => true]);
    }

    public function broadcasts(): View
    {
        return view('settings::notifications.broadcasts');
    }

    public function createBroadcast(): View
    {
        return view('settings::notifications.create-broadcast', [
            'audiences' => NotificationAudience::cases(),
            'types' => NotificationType::cases(),
        ]);
    }

    public function broadcastsData(Request $request): JsonResponse
    {
        $result = $this->service->getBroadcastData([
            'search' => $request->input('search.value'),
            'start' => (int) $request->input('start', 0),
            'length' => (int) $request->input('length', 10),
        ]);

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $result['total'],
            'recordsFiltered' => $result['filtered'],
            'data' => $result['rows']->map(fn ($batch) => [
                'id' => $batch->id,
                'title' => e($batch->payload['title_ar'] ?? __('General Notification')),
                'payload' => $batch->payload ?? [],
                'audience' => e(NotificationAudience::tryFrom($batch->audience_type)?->label() ?? $batch->audience_type),
                'recipients' => $batch->recipients_count,
                'status' => e(__($batch->status)),
                'scheduled_at' => $batch->scheduled_at?->format('Y-m-d H:i') ?? '-',
                'created_at' => $batch->created_at?->format('Y-m-d H:i'),
            ])->values(),
        ]);
    }

    public function storeBroadcast(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'audience_type' => ['required', 'in:all,employees,teachers,guardians'],
            'title_ar' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'message_ar' => ['required', 'string', 'max:5000'],
            'message_en' => ['nullable', 'string', 'max:5000'],
            'is_scheduled' => ['nullable', 'boolean'],
            'scheduled_at' => ['required_if:is_scheduled,1', 'nullable', 'date', 'after:now'],
        ]);

        $validated['action_url'] = route('portal.notifications.index', [], false);

        $result = $this->service->sendBroadcast($validated, (int) auth()->id());

        return redirect()->route('notifications.broadcasts')->with('success', $result['scheduled']
            ? __('General notification scheduled successfully.')
            : __('General notification sent successfully to :count users.', ['count' => $result['recipients']]));
    }

    public function resendBroadcast(\Modules\Settings\Models\NotificationBatch $batch): RedirectResponse
    {
        $payload = $batch->payload ?? [];
        $result = $this->service->sendBroadcast([
            'audience_type' => $batch->audience_type,
            'title_ar' => $payload['title_ar'] ?? __('General Notification'),
            'title_en' => $payload['title_en'] ?? null,
            'message_ar' => $payload['message_ar'] ?? '',
            'message_en' => $payload['message_en'] ?? null,
            'action_url' => $payload['action_url'] ?? route('portal.notifications.index', [], false),
            'is_scheduled' => false,
        ], (int) auth()->id());

        return redirect()->route('notifications.broadcasts')->with('success', __('General notification resent successfully to :count users.', ['count' => $result['recipients']]));
    }
}
