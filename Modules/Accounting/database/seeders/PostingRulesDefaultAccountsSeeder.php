<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\PostingRuleService;

class PostingRulesDefaultAccountsSeeder extends Seeder
{
    /**
     * Default accurate account codes & journal codes mapped against the Astro/ERP Chart of Accounts.
     */
    protected array $defaults = [
        // 1. Purchases & Suppliers
        PostingRuleService::RULE_PURCHASE_CREDIT => [
            'debit'   => '1114141005', // المخزون الرئيسي للمشتريات
            'credit'  => '2113111001', // الموردين
            'journal' => 'GJ',
        ],
        PostingRuleService::RULE_PURCHASE_CASH => [
            'debit'   => '1114141005', // المخزون الرئيسي للمشتريات
            'credit'  => '1111161001', // نقدية بالصندوق
            'journal' => 'CSH',
        ],
        PostingRuleService::RULE_PURCHASE_DISCOUNT => [
            'debit'   => '2113111001', // الموردين
            'credit'  => '4111141001', // إيرادات أخرى (خصم مكتسب)
            'journal' => 'GJ',
        ],
        PostingRuleService::RULE_SUPPLIER_PAYMENT => [
            'debit'   => '2113111001', // الموردين
            'credit'  => '1111161001', // نقدية بالصندوق
            'journal' => 'CSH',
        ],

        // 2. Students & Collections
        PostingRuleService::RULE_STUDENT_FEE_FULL => [
            'debit'   => '1113111001', // رسوم الطالب مستحقة القبض
            'credit'  => '4111111001', // دخل الرسوم الدراسية
            'journal' => 'GJ',
        ],
        PostingRuleService::RULE_STUDENT_FEE_INSTALLMENT => [
            'debit'   => '1113111001', // رسوم الطالب مستحقة القبض
            'credit'  => '4111111001', // دخل الرسوم الدراسية
            'journal' => 'GJ',
        ],
        PostingRuleService::RULE_ACTIVITY_SUBSCRIPTION => [
            'debit'   => '1113111001', // رسوم الطالب مستحقة القبض
            'credit'  => '4112211001', // دخل رسوم الرحلات / الأنشطة
            'journal' => 'GJ',
        ],
        PostingRuleService::RULE_PACKAGE_SUBSCRIPTION => [
            'debit'   => '1113111001', // رسوم الطالب مستحقة القبض
            'credit'  => '4112381001', // دخل نادي بعد المدرسة / الباقات
            'journal' => 'GJ',
        ],

        // 3. Store
        PostingRuleService::RULE_PRODUCT_ORDER_SALE => [
            'debit'   => '1113111001', // رسوم الطالب مستحقة القبض
            'credit'  => '4112111001', // دخل المبيعات الموحدة (الحالية)
            'journal' => 'GJ',
        ],
        PostingRuleService::RULE_PRODUCT_ORDER_COGS => [
            'debit'   => '4112121001', // تكلفة الزي الرسمي / COGS
            'credit'  => '1114141005', // المخزون الرئيسي للمشتريات
            'journal' => 'GJ',
        ],

        // 4. Year-End Closing
        PostingRuleService::RULE_FISCAL_YEAR_CLOSING => [
            'debit'   => '3311111001', // الأرباح المحتجزة
            'credit'  => '3311111001', // الأرباح المحتجزة
            'journal' => 'GJ',
        ],
    ];

    public function run(): void
    {
        $service = app(PostingRuleService::class);
        $entities = Entity::all();

        foreach ($entities as $entity) {
            $service->ensureDefaultRulesForEntity($entity->id);

            $accountsByCode = Account::where('entity_id', $entity->id)
                ->where('allow_posting', true)
                ->where('is_active', true)
                ->where('is_group', false)
                ->pluck('id', 'code');

            $journalsByCode = Journal::where('entity_id', $entity->id)
                ->where('is_active', true)
                ->pluck('id', 'code');

            $fallbackJournalId = $journalsByCode['GJ'] ?? $journalsByCode->first();

            foreach ($this->defaults as $ruleKey => $map) {
                $rule = PostingRule::where('entity_id', $entity->id)
                    ->where('rule_key', $ruleKey)
                    ->first();

                if (! $rule) {
                    continue;
                }

                $debitId   = $accountsByCode[$map['debit']] ?? $rule->debit_account_id;
                $creditId  = $accountsByCode[$map['credit']] ?? $rule->credit_account_id;
                $journalId = $journalsByCode[$map['journal']] ?? $fallbackJournalId ?? $rule->journal_id;

                $rule->update([
                    'debit_account_id'  => $debitId,
                    'credit_account_id' => $creditId,
                    'journal_id'        => $journalId,
                    'auto_post'         => true,
                    'is_active'         => true,
                ]);
            }

            $this->command?->info("Seeded default posting rules for entity {$entity->code} (ID: {$entity->id}).");
        }
    }
}
