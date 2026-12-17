<?php

namespace Modules\HR\Services;

use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\HR\Repositories\Contracts\WorkPolicyRepositoryInterface;
use Spatie\Permission\Models\Role;

class WorkPolicyService
{
    //======================
    public function __construct(
        protected WorkPolicyRepositoryInterface $repository
    ) {}

    //======================
    /**
     * Get all data needed for the Work Policies settings view.
     */
    public function getSettingsViewData(): array
    {
        $groupedPolicies = $this->repository->getGroupedPolicies();
        $sickLeaveTiers  = $this->repository->getSickLeaveTiers();
        $eosRules        = $this->repository->getEosRules();

        $decodeChain = function (string $key, string $fallback = '[]'): array {
            $raw = $this->repository->getPolicyValue($key, $fallback);
            return is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
        };

        return [
            'policies'                   => $groupedPolicies,
            'sickLeaveTiers'             => $sickLeaveTiers,
            'eosRules'                   => $eosRules,
            'customApprovalChains'       => [
                'permissions' => $decodeChain('custom_approval_chain_permissions', $this->repository->getPolicyValue('custom_approval_chain', '[]')),
                'leaves'      => $decodeChain('custom_approval_chain_leaves'),
                'loans'       => $decodeChain('custom_approval_chain_loans'),
                'clearance'   => $decodeChain('custom_approval_chain_clearance'),
            ],
            'approvalUsers'              => User::select('id', 'name', 'email')->orderBy('name')->get(),
            'approvalRoles'              => Role::where('guard_name', 'web')->select('id', 'name')->orderBy('name')->get(),
        ];
    }

    //======================
    /**
     * Save/Update work policies, sick leave tiers, and EOS rules.
     */
    public function saveWorkPolicies(array $payload): bool
    {
        return DB::transaction(function () use ($payload) {
            foreach (['permissions', 'leaves', 'loans', 'clearance'] as $chainType) {
                $inputKey = "custom_approval_chain_{$chainType}";
                if (isset($payload[$inputKey]) && is_array($payload[$inputKey])) {
                    $steps = [];
                    $order = 1;
                    foreach ($payload[$inputKey] as $step) {
                        $type = ($step['approver_type'] ?? 'user') === 'role' ? 'role' : 'user';
                        $userId = $type === 'user' ? ($step['approver_user_id'] ?? null) : null;
                        $roleName = $type === 'role' ? ($step['approver_role_name'] ?? null) : null;

                        if (empty($userId) && empty($roleName)) {
                            continue;
                        }

                        $steps[] = [
                            'step_order'         => $order++,
                            'step_name'          => trim((string) ($step['step_name'] ?? '')),
                            'approver_type'      => $type,
                            'approver_user_id'   => $userId ? (int) $userId : null,
                            'approver_role_name' => $roleName ? (string) $roleName : null,
                        ];
                    }
                    $payload['policies'][$inputKey] = json_encode($steps, JSON_UNESCAPED_UNICODE);
                }
            }

            // 1. Update general key-value policies
            if (isset($payload['policies']) && is_array($payload['policies'])) {
                $this->repository->updatePoliciesBatch($payload['policies']);
            }

            // Re-sync pending exit clearances that have no acted approval steps yet
            if (isset($payload['policies']['custom_approval_chain_clearance']) || isset($payload['policies']['clearance_approval_workflow'])) {
                $chainService = app(ApprovalChainService::class);
                \Modules\HR\Models\ExitClearance::where('status', \Modules\HR\Enums\ExitClearanceStatus::PENDING->value)
                    ->whereDoesntHave('approvalSteps', fn($q) => $q->where('status', '!=', 'pending'))
                    ->each(function ($clearance) use ($chainService) {
                        $clearance->approvalSteps()->delete();
                        $chainService->initializeChain($clearance, 'clearance');
                    });
            }

            // 2. Synchronize sick leave tiers if provided
            if (isset($payload['sick_leave_tiers']) && is_array($payload['sick_leave_tiers'])) {
                $this->repository->syncSickLeaveTiers($payload['sick_leave_tiers']);
            }

            // 3. Synchronize EOS calculation rules if provided
            if (isset($payload['eos_rules']) && is_array($payload['eos_rules'])) {
                $this->repository->syncEosRules($payload['eos_rules']);
            }

            return true;
        });
    }

    //======================
    /**
     * Reset all HR work policies to factory defaults.
     */
    public function resetToDefaults(): void
    {
        $this->repository->resetToDefaults();
    }

    //======================
    /**
     * Convenient getter for any policy value.
     */
    public function getPolicy(string $key, mixed $default = null): mixed
    {
        return $this->repository->getPolicyValue($key, $default);
    }
}
