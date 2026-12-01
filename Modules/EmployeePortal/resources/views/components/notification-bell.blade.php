@php
    $portalUser = auth()->user();
    $roleNames = $portalUser ? $portalUser->getRoleNames()->toArray() : [];
    $isPortalApprover = $portalUser && (
        $portalUser->can('portal.approvals.view') ||
        $portalUser->hasRole('Super Admin') ||
        \Modules\HR\Models\HrApprovalStep::where('approver_user_id', $portalUser->id)->exists() ||
        (!empty($roleNames) && \Modules\HR\Models\HrApprovalStep::whereIn('approver_role_name', $roleNames)->exists())
    );
    $pendingApprovalsCount = 0;
    if ($isPortalApprover) {
        $pendingApprovalsCount = \Modules\HR\Models\HrApprovalStep::where('status', 'pending')
            ->where(function ($q) use ($portalUser, $roleNames) {
                $q->where(function ($q2) use ($portalUser) {
                    $q2->where('approver_type', 'user')->where('approver_user_id', $portalUser->id);
                });
                if (!empty($roleNames)) {
                    $q->orWhere(function ($q2) use ($roleNames) {
                        $q2->where('approver_type', 'role')->whereIn('approver_role_name', $roleNames);
                    });
                }
            })
            ->get()
            ->filter(function ($step) {
                $minOrder = \Modules\HR\Models\HrApprovalStep::where('approvable_type', $step->approvable_type)
                    ->where('approvable_id', $step->approvable_id)
                    ->where('status', 'pending')
                    ->min('step_order');
                return (int) $step->step_order === (int) $minOrder;
            })
            ->count();
    }
@endphp
<div class="d-flex align-items-center gap-2">
    @if($isPortalApprover)
        <a href="{{ route('portal.approvals.index') }}" class="portal-global-bell-btn {{ $pendingApprovalsCount > 0 ? 'has-unread' : '' }}" aria-label="{{ __('Pending Approvals') }}" title="{{ __('Pending Approvals') }}">
            <i class="bx bx-check-shield"></i>
            @if($pendingApprovalsCount > 0)
                <span class="portal-global-bell-badge">{{ $pendingApprovalsCount > 99 ? '99+' : $pendingApprovalsCount }}</span>
            @endif
        </a>
    @endif
    <a href="{{ route('portal.notifications.index') }}" class="portal-global-bell-btn {{ ($portalUnreadNotificationsCount ?? 0) > 0 ? 'has-unread' : '' }}" aria-label="{{ __('Notifications') }}">
        <i class="bx {{ ($portalUnreadNotificationsCount ?? 0) > 0 ? 'bxs-bell' : 'bx-bell' }}"></i>
        @if(($portalUnreadNotificationsCount ?? 0) > 0)
            <span class="portal-global-bell-badge" id="portalGlobalBellCount">{{ $portalUnreadNotificationsCount > 99 ? '99+' : $portalUnreadNotificationsCount }}</span>
        @endif
    </a>
</div>
