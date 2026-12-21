<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Repositories\Contracts\PostingRuleRepositoryInterface;

class PostingRuleService
{
    public const RULE_PURCHASE_CREDIT = 'purchase_credit';
    public const RULE_PURCHASE_CASH = 'purchase_cash';
    public const RULE_PURCHASE_DISCOUNT = 'purchase_discount';
    public const RULE_SUPPLIER_PAYMENT = 'supplier_payment';

    public function __construct(
        protected PostingRuleRepositoryInterface $repository
    ) {}

    public function getRulesForEntity(int $entityId, ?string $module = 'purchases'): Collection
    {
        $this->ensureDefaultRulesForEntity($entityId);

        return $this->repository->getForEntity($entityId, $module);
    }

    public function getRule(int $entityId, string $ruleKey): ?PostingRule
    {
        $this->ensureDefaultRulesForEntity($entityId);

        return $this->repository->findByKey($entityId, $ruleKey);
    }

    public function bulkUpdate(int $entityId, array $rulesPayload, ?int $userId = null): void
    {
        DB::transaction(function () use ($entityId, $rulesPayload, $userId) {
            $existing = $this->repository->getForEntity($entityId)->keyBy('id');

            foreach ($rulesPayload as $ruleId => $data) {
                $rule = $existing->get((int) $ruleId);
                if (!$rule) {
                    continue;
                }

                $this->repository->updateRule($rule, [
                    'debit_account_id' => !empty($data['debit_account_id']) ? (int) $data['debit_account_id'] : null,
                    'credit_account_id' => !empty($data['credit_account_id']) ? (int) $data['credit_account_id'] : null,
                    'journal_id' => !empty($data['journal_id']) ? (int) $data['journal_id'] : null,
                    'auto_post' => !empty($data['auto_post']),
                    'is_active' => !empty($data['is_active']),
                    'updated_by' => $userId ?? auth()->id(),
                ]);
            }
        });
    }

    public function ensureDefaultRulesForEntity(int $entityId): void
    {
        $accountsByCode = Account::where('entity_id', $entityId)
            ->whereIn('code', ['11080101', '21010101', '11010101', '410301'])
            ->pluck('id', 'code');

        $purchaseJournal = Journal::where('entity_id', $entityId)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = ? THEN 0 WHEN type = ? THEN 1 ELSE 2 END", [
                JournalType::PURCHASE->value,
                JournalType::GENERAL->value,
            ])
            ->first();

        $paymentJournal = Journal::where('entity_id', $entityId)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type IN (?, ?) THEN 0 WHEN type = ? THEN 1 ELSE 2 END", [
                JournalType::CASH->value,
                JournalType::BANK->value,
                JournalType::GENERAL->value,
            ])
            ->first();

        $defaults = [
            [
                'rule_key' => self::RULE_PURCHASE_CREDIT,
                'module' => 'purchases',
                'title_ar' => 'فاتورة شراء بضاعة - آجل (استحقاق الموردين)',
                'title_en' => 'Purchase Invoice - Credit (Supplier Payable)',
                'description_ar' => 'يثبت إضافة البضاعة للمخزون (مدين) واستحقاق قيمة الفاتورة لحساب الموردين (دائن).',
                'description_en' => 'Debits inventory stock and credits accounts payable (suppliers).',
                'debit_account_id' => $accountsByCode['11080101'] ?? null,
                'credit_account_id' => $accountsByCode['21010101'] ?? null,
                'journal_id' => $purchaseJournal?->id,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'rule_key' => self::RULE_PURCHASE_CASH,
                'module' => 'purchases',
                'title_ar' => 'فاتورة شراء بضاعة - نقدي',
                'title_en' => 'Purchase Invoice - Cash',
                'description_ar' => 'يثبت إضافة البضاعة للمخزون (مدين) مع خروج النقدية من الصندوق/البنك (دائن).',
                'description_en' => 'Debits inventory stock and credits cash or bank account directly.',
                'debit_account_id' => $accountsByCode['11080101'] ?? null,
                'credit_account_id' => $accountsByCode['11010101'] ?? null,
                'journal_id' => $purchaseJournal?->id,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'rule_key' => self::RULE_PURCHASE_DISCOUNT,
                'module' => 'purchases',
                'title_ar' => 'خصم مكتسب وتخفيضات من موردي البضاعة',
                'title_en' => 'Earned Purchase Discount from Suppliers',
                'description_ar' => 'يثبت الخصم الممنوح لنا من المورد كإيراد تخفيض (دائن) ويخفض استحقاق المورد (مدين).',
                'description_en' => 'Records supplier discount as other income (credit) and reduces supplier payable (debit).',
                'debit_account_id' => $accountsByCode['21010101'] ?? null,
                'credit_account_id' => $accountsByCode['410301'] ?? null,
                'journal_id' => $purchaseJournal?->id,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'rule_key' => self::RULE_SUPPLIER_PAYMENT,
                'module' => 'purchases',
                'title_ar' => 'سداد مستحقات الموردين',
                'title_en' => 'Supplier Payment Settlement',
                'description_ar' => 'يثبت سداد دفعة للمورد بتخفيض حساب الموردين (مدين) وخروج النقدية من الصندوق/البنك (دائن).',
                'description_en' => 'Debits supplier payable and credits cash or bank upon invoice payment.',
                'debit_account_id' => $accountsByCode['21010101'] ?? null,
                'credit_account_id' => $accountsByCode['11010101'] ?? null,
                'journal_id' => $paymentJournal?->id ?? $purchaseJournal?->id,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 4,
            ],
        ];

        foreach ($defaults as $item) {
            $ruleKey = $item['rule_key'];
            unset($item['rule_key']);
            $this->repository->upsertRule($entityId, $ruleKey, $item);
        }
    }
}
