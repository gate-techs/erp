<?php

namespace Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use Modules\HR\Models\AstroListenMessage;
use Modules\HR\Notifications\ApprovalChainPopupNotification;

class AstroListenController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        abort_unless($user && $user->can('hr.astro-listens.view'), 403);

        $query = AstroListenMessage::with(['employee.translations', 'employee.department.translations', 'replier'])
            ->latest();

        if ($request->filled('status') && in_array($request->status, ['pending', 'replied'], true)) {
            $query->where('status', $request->status);
        }

        $messages = $query->paginate(20)->withQueryString();

        return view('hr::astro_listens.index', compact('messages'));
    }

    public function reply(Request $request, int $id): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('hr.astro-listens.reply') || $user->can('hr.astro-listens.view')), 403);

        $validated = $request->validate([
            'admin_reply' => ['required', 'string', 'max:3000'],
        ]);

        $msg = AstroListenMessage::with('user')->findOrFail($id);

        $msg->update([
            'admin_reply' => $validated['admin_reply'],
            'replied_by'  => $user->id,
            'replied_at'  => now(),
            'status'      => 'replied',
        ]);

        if ($msg->user) {
            Notification::send($msg->user, new ApprovalChainPopupNotification([
                'title'   => __('Reply to Your Astro Listens Message'),
                'message' => __('Management replied to: :subject', ['subject' => $msg->subject]),
                'url'     => route('portal.astro-listens.index'),
                'type'    => 'astro_listens_reply',
            ]));
        }

        return redirect()
            ->route('hr.astro-listens.index')
            ->with('success', __('Reply sent to employee successfully.'));
    }
}
