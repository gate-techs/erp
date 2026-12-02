<?php

namespace Modules\HR\Services;

use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\HR\Enums\LeaveRequestStatus;
use Modules\HR\Enums\PermissionRequestStatus;
use Modules\HR\Models\HrApprovalStep;
use Modules\HR\Models\HrWorkPolicy;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\PermissionRequest;
use Modules\HR\Notifications\ApprovalChainPopupNotification;

class ApprovalChainService
{
    /**
     * Check if a user is configured as an approver in any approval chain policy or has pending/past steps.
     */
    public static function isUserConfiguredApprover(User $user): bool
    {
        if ($user->can('portal.approvals.view') || $user->hasRole('Super Admin')) {
            return true;
        }

        $roleNames = $user->getRoleNames()->toArray();

        foreach (['custom_approval_chain_permissions', 'custom_approval_chain_leaves', 'custom_approval_chain_loans', 'custom_approval_chain_clearance', 'custom_approval_chain'] as $key) {
            $raw = HrWorkPolicy::getVal($key, '[]');
            $steps = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
            foreach ($steps as $step) {
                if (($step['approver_type'] ?? 'user') === 'user' && (int) ($step['approver_user_id'] ?? 0) === (int) $user->id) {
                    return true;
                }
                if (($step['approver_type'] ?? '') === 'role' && ! empty($step['approver_role_name']) && in_array($step['approver_role_name'], $roleNames, true)) {
                    return true;
                }
            }
        }

        if (HrApprovalStep::where('approver_user_id', $user->id)->exists()) {
            return true;
        }

        return ! empty($roleNames) && HrApprovalStep::whereIn('approver_role_name', $roleNames)->exists();
    }

    /**
     * Check if the custom multi-level approval chain is enabled for the given request type.
     */
    public function isCustomChainEnabledFor(string $requestType): bool
    {
        return match ($requestType) {
            'leave'     => HrWorkPolicy::getVal('leave_approval_workflow') === 'custom_chain',
            'loan'      => HrWorkPolicy::getVal('loan_approval_workflow') === 'custom_chain',
            'clearance' => HrWorkPolicy::getVal('clearance_approval_workflow') === 'custom_chain',
            default     => HrWorkPolicy::getVal('approval_workflow') === 'custom_chain',
        };
    }

    /**
     * Initialize ordered approval steps for a LeaveRequest, PermissionRequest, or Loan.
     */
    public function initializeChain(Model $requestModel, string $requestType): void
    {
        if (! $this->isCustomChainEnabledFor($requestType)) {
            return;
        }

        $policyKey = match ($requestType) {
            'leave'     => 'custom_approval_chain_leaves',
            'loan'      => 'custom_approval_chain_loans',
            'clearance' => 'custom_approval_chain_clearance',
            default     => 'custom_approval_chain_permissions',
        };

        $raw = HrWorkPolicy::getVal($policyKey, '[]');
        $steps = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);

        if (empty($steps)) {
            return;
        }

        DB::transaction(function () use ($requestModel, $steps) {
            foreach ($steps as $idx => $step) {
                HrApprovalStep::create([
                    'approvable_type'    => get_class($requestModel),
                    'approvable_id'      => $requestModel->id,
                    'step_order'         => $step['step_order'] ?? ($idx + 1),
                    'step_name'          => $step['step_name'] ?? ('Step ' . ($idx + 1)),
                    'approver_type'      => $step['approver_type'] ?? 'user',
                    'approver_user_id'   => $step['approver_user_id'] ?? null,
                    'approver_role_name' => $step['approver_role_name'] ?? null,
                    'status'             => 'pending',
                ]);
            }
        });

        $firstStep = $this->getCurrentPendingStep($requestModel);
        if ($firstStep) {
            $this->notifyStepApprovers($requestModel, $firstStep);
        }
    }

    /**
     * Get the current pending step (lowest step_order with status = pending).
     */
    public function getCurrentPendingStep(Model $requestModel): ?HrApprovalStep
    {
        return HrApprovalStep::where('approvable_type', get_class($requestModel))
            ->where('approvable_id', $requestModel->id)
            ->where('status', 'pending')
            ->orderBy('step_order')
            ->first();
    }

    /**
     * Determine if a user is authorized to act on a specific approval step.
     */
    public function canUserApproveStep(User $user, HrApprovalStep $step): bool
    {
        if ($step->approver_type === 'role' && ! empty($step->approver_role_name)) {
            return $user->hasRole($step->approver_role_name);
        }

        return (int) $step->approver_user_id === (int) $user->id;
    }

    /**
     * Approve the current pending step and advance the chain.
     *
     * @return array{completed: bool, next_step: ?HrApprovalStep, current_step: HrApprovalStep}
     */
    public function approveStep(Model $requestModel, User $actor, ?string $notes = null): array
    {
        $currentStep = $this->getCurrentPendingStep($requestModel);
        if (! $currentStep) {
            throw new Exception(__('No pending approval step found for this request.'));
        }

        if (! $this->canUserApproveStep($actor, $currentStep) && ! $actor->hasRole('Super Admin')) {
            throw new Exception(__('You are not authorized to approve this step.'));
        }

        DB::transaction(function () use ($currentStep, $actor, $notes) {
            $currentStep->update([
                'status'   => 'approved',
                'acted_by' => $actor->id,
                'acted_at' => now(),
                'notes'    => $notes,
            ]);
        });

        $nextStep = $this->getCurrentPendingStep($requestModel);
        $completed = $nextStep === null;

        if ($completed) {
            $approvedStatus = $requestModel instanceof LeaveRequest
                ? LeaveRequestStatus::APPROVED
                : PermissionRequestStatus::APPROVED;

            $requestModel->update([
                'status'         => $approvedStatus,
                'hr_approved_by' => $actor->id,
                'hr_approved_at' => now(),
            ]);
        } else {
            $this->notifyStepApprovers($requestModel, $nextStep);
        }

        $this->notifyEmployeeOnStepAction($requestModel, $currentStep, 'approved', $actor, $completed);

        return [
            'completed'    => $completed,
            'next_step'    => $nextStep,
            'current_step' => $currentStep,
        ];
    }

    /**
     * Reject the current pending step and mark the request as rejected.
     */
    public function rejectStep(Model $requestModel, User $actor, string $reason): void
    {
        $currentStep = $this->getCurrentPendingStep($requestModel);
        if (! $currentStep) {
            throw new Exception(__('No pending approval step found for this request.'));
        }

        if (! $this->canUserApproveStep($actor, $currentStep) && ! $actor->hasRole('Super Admin')) {
            throw new Exception(__('You are not authorized to reject this step.'));
        }

        DB::transaction(function () use ($requestModel, $currentStep, $actor, $reason) {
            $currentStep->update([
                'status'   => 'rejected',
                'acted_by' => $actor->id,
                'acted_at' => now(),
                'notes'    => $reason,
            ]);

            $rejectedStatus = $requestModel instanceof LeaveRequest
                ? LeaveRequestStatus::REJECTED
                : PermissionRequestStatus::REJECTED;

            $requestModel->update([
                'status'           => $rejectedStatus,
                'rejection_reason' => $reason,
            ]);
        });

        $this->notifyEmployeeOnStepAction($requestModel, $currentStep, 'rejected', $actor, false, $reason);
    }

    /**
     * Resolve all users who should receive the popup notification for a step.
     */
    protected function resolveStepUsers(HrApprovalStep $step): Collection
    {
        if ($step->approver_type === 'role' && ! empty($step->approver_role_name)) {
            return User::role($step->approver_role_name)->get();
        }

        if ($step->approver_user_id) {
            return User::where('id', $step->approver_user_id)->get();
        }

        return collect();
    }

    protected function notifyStepApprovers(Model $requestModel, HrApprovalStep $step): void
    {
        $users = $this->resolveStepUsers($step);
        if ($users->isEmpty()) {
            return;
        }

        $employeeName = $requestModel->employee?->full_name ?? __('Employee');
        $typeLabel = $requestModel instanceof LeaveRequest ? __('Leave Request') : __('Permission Request');

        Notification::send($users, new ApprovalChainPopupNotification([
            'event'        => 'pending_approval',
            'title'        => __('New Approval Required'),
            'message'      => __(':type from :employee requires your approval (:step).', [
                'type'     => $typeLabel,
                'employee' => $employeeName,
                'step'     => $step->step_name ?: ('Step ' . $step->step_order),
            ]),
            'request_type' => $requestModel instanceof LeaveRequest ? 'leave' : 'permission',
            'request_id'   => $requestModel->id,
            'step_order'   => $step->step_order,
            'step_name'    => $step->step_name,
        ]));
    }

    protected function notifyEmployeeOnStepAction(
        Model $requestModel,
        HrApprovalStep $step,
        string $action,
        User $actor,
        bool $completed,
        ?string $reason = null
    ): void {
        $employeeUser = $requestModel->employee?->user;
        if (! $employeeUser) {
            return;
        }

        $typeLabel = $requestModel instanceof LeaveRequest ? __('Leave Request') : __('Permission Request');

        if ($action === 'rejected') {
            $title = __('Request Rejected');
            $message = __(':type was rejected at :step by :actor.', [
                'type'  => $typeLabel,
                'step'  => $step->step_name ?: ('Step ' . $step->step_order),
                'actor' => $actor->name,
            ]);
        } elseif ($completed) {
            $title = __('Request Fully Approved');
            $message = __('Your :type has been fully approved.', ['type' => $typeLabel]);
        } else {
            $title = __('Step Approved');
            $message = __('Your :type was approved at :step by :actor and moved to the next level.', [
                'type'  => $typeLabel,
                'step'  => $step->step_name ?: ('Step ' . $step->step_order),
                'actor' => $actor->name,
            ]);
        }

        $employeeUser->notify(new ApprovalChainPopupNotification([
            'event'        => $action === 'rejected' ? 'step_rejected' : ($completed ? 'fully_approved' : 'step_approved'),
            'title'        => $title,
            'message'      => $message,
            'reason'       => $reason,
            'request_type' => $requestModel instanceof LeaveRequest ? 'leave' : 'permission',
            'request_id'   => $requestModel->id,
            'step_order'   => $step->step_order,
            'step_name'    => $step->step_name,
        ]));
    }
}
