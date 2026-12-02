<?php

namespace Modules\HR\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\HR\Models\HrWorkPolicy;

class ApprovalWorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $findUserId = function (array $patterns): ?int {
            foreach ($patterns as $pattern) {
                $user = User::where('name', 'like', "%{$pattern}%")->first();
                if ($user) {
                    return $user->id;
                }
            }

            return User::value('id');
        };

        $defaultChain = [
            [
                'step_order'         => 1,
                'step_name'          => 'Academic Supervisor / Bamah - Tagharid',
                'approver_type'      => 'user',
                'approver_user_id'   => $findUserId(['Tagharid', 'تغاريد', 'Bamah']),
                'approver_role_name' => null,
            ],
            [
                'step_order'         => 2,
                'step_name'          => 'Manager / Rawan',
                'approver_type'      => 'user',
                'approver_user_id'   => $findUserId(['Rawan', 'روان']),
                'approver_role_name' => null,
            ],
            [
                'step_order'         => 3,
                'step_name'          => 'Human Resource / Hassan',
                'approver_type'      => 'user',
                'approver_user_id'   => $findUserId(['Hassan', 'حسان']),
                'approver_role_name' => null,
            ],
        ];

        $encodedChain = json_encode($defaultChain, JSON_UNESCAPED_UNICODE);

        $policies = [
            'approval_workflow'                 => ['group' => 'permissions', 'value' => 'custom_chain', 'type' => 'string'],
            'leave_approval_workflow'           => ['group' => 'general',     'value' => 'custom_chain', 'type' => 'string'],
            'loan_approval_workflow'            => ['group' => 'loans',       'value' => 'custom_chain', 'type' => 'string'],
            'clearance_approval_workflow'       => ['group' => 'clearance',   'value' => 'custom_chain', 'type' => 'string'],
            'custom_approval_chain_permissions' => ['group' => 'general',     'value' => $encodedChain,  'type' => 'string'],
            'custom_approval_chain_leaves'      => ['group' => 'general',     'value' => $encodedChain,  'type' => 'string'],
            'custom_approval_chain_loans'       => ['group' => 'general',     'value' => $encodedChain,  'type' => 'string'],
            'custom_approval_chain_clearance'   => ['group' => 'general',     'value' => $encodedChain,  'type' => 'string'],
        ];

        foreach ($policies as $key => $meta) {
            HrWorkPolicy::updateOrCreate(
                ['key' => $key],
                [
                    'group'      => $meta['group'],
                    'value'      => $meta['value'],
                    'type'       => $meta['type'],
                    'label_ar'   => $key,
                    'label_en'   => $key,
                    'sort_order' => 99,
                ]
            );
        }
    }
}
