<?php

namespace Modules\EmployeePortal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use Modules\HR\Models\AstroListenMessage;
use Modules\HR\Notifications\ApprovalChainPopupNotification;

class AstroListenPortalController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $messages = AstroListenMessage::where('user_id', $user->id)
            ->with('replier')
            ->latest()
            ->get();

        return view('employeeportal::astro_listens.index', compact('messages'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        $user = Auth::user();
        $employee = $user->employee;

        if (! $employee) {
            return redirect()->back()->with('error', __('No employee profile linked to your account.'));
        }

        $record = AstroListenMessage::create([
            'employee_id' => $employee->id,
            'user_id'     => $user->id,
            'subject'     => $validated['subject'],
            'message'     => $validated['message'],
            'status'      => 'pending',
        ]);

        // Notify users who have hr.astro-listens.view permission
        $recipients = User::permission('hr.astro-listens.view')
            ->where('id', '!=', $user->id)
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new ApprovalChainPopupNotification([
                'title'   => __('New Astro Listens Message'),
                'message' => __(':employee sent a new message: :subject', [
                    'employee' => $employee->name ?? $user->name,
                    'subject'  => $record->subject,
                ]),
                'url'     => route('hr.astro-listens.index'),
                'type'    => 'astro_listens',
            ]));
        }

        return redirect()
            ->route('portal.astro-listens.index')
            ->with('success', __('Your message has been sent successfully.'));
    }

    public function inbox(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user && $user->can('hr.astro-listens.view'), 403);

        $statusFilter = $request->input('status', 'all');
        $allMessages = AstroListenMessage::with(['employee.translations', 'employee.department.translations', 'replier'])
            ->latest()
            ->get();

        $counts = [
            'all'     => $allMessages->count(),
            'pending' => $allMessages->where('status', 'pending')->count(),
            'replied' => $allMessages->where('status', 'replied')->count(),
        ];

        $messages = match ($statusFilter) {
            'pending' => $allMessages->where('status', 'pending'),
            'replied' => $allMessages->where('status', 'replied'),
            default   => $allMessages,
        };

        return view('employeeportal::astro_listens.inbox', compact('messages', 'counts', 'statusFilter'));
    }

    public function reply(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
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
            ->route('portal.astro-listens.inbox')
            ->with('success', __('Reply sent to employee successfully.'));
    }
}
