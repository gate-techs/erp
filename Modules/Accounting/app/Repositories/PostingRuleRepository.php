<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Support\Collection;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Repositories\Contracts\PostingRuleRepositoryInterface;

class PostingRuleRepository implements PostingRuleRepositoryInterface
{
    public function getForEntity(int $entityId, ?string $module = null): Collection
    {
        return PostingRule::with([
            'debitAccount.translations',
            'creditAccount.translations',
            'journal.translations',
        ])
            ->where('entity_id', $entityId)
            ->when($module, fn ($q) => $q->where('module', $module))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function findByKey(int $entityId, string $ruleKey): ?PostingRule
    {
        return PostingRule::with(['debitAccount', 'creditAccount', 'journal'])
            ->where('entity_id', $entityId)
            ->where('rule_key', $ruleKey)
            ->first();
    }

    public function upsertRule(int $entityId, string $ruleKey, array $attributes): PostingRule
    {
        return PostingRule::firstOrCreate(
            ['entity_id' => $entityId, 'rule_key' => $ruleKey],
            $attributes
        );
    }

    public function updateRule(PostingRule $rule, array $data): PostingRule
    {
        $rule->update($data);

        return $rule->fresh();
    }
}
