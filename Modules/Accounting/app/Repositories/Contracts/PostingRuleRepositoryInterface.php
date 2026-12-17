<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Accounting\Models\PostingRule;

interface PostingRuleRepositoryInterface
{
    public function getForEntity(int $entityId, ?string $module = null): Collection;

    public function findByKey(int $entityId, string $ruleKey): ?PostingRule;

    public function upsertRule(int $entityId, string $ruleKey, array $attributes): PostingRule;

    public function updateRule(PostingRule $rule, array $data): PostingRule;
}
