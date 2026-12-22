<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\PostingRuleService;

class StudentFeePostingRulesSeeder extends Seeder
{
    /**
     * Unified student fee posting rules mapped by account code so the seeder
     * is safe and idempotent across local and production environments.
     */
    protected array $rules = [
        [
            'rule_key'       => PostingRuleService::RULE_STUDENT_FEE_FULL,
            'title_ar'       => 'الرسوم الدراسية',
            'title_en'       => 'Tuition Fees',
            'description_ar' => 'تحصيل الرسوم الدراسية (سداد كامل أو قسط): مدين ذمم الطلاب ودائن إيراد الرسوم الدراسية.',
            'description_en' => 'Collects tuition fees (full or installment): debits the student receivable and credits tuition revenue.',
            'debit_code'     => '1113111001',
            'credit_code'    => '4111111001',
            'sort_order'     => 5,
        ],
        [
            'rule_key'       => PostingRuleService::RULE_STUDENT_REGISTRATION_FEE,
            'title_ar'       => 'رسوم التسجيل',
            'title_en'       => 'Registration Fees',
            'description_ar' => 'تحصيل رسوم التسجيل للطلاب: مدين ذمم الطلاب ودائن إيراد رسوم التسجيل.',
            'description_en' => 'Collects student registration fees: debits the student receivable and credits registration fee revenue.',
            'debit_code'     => '1113111001',
            'credit_code'    => '4111121001',
            'sort_order'     => 6,
        ],
        [
            'rule_key'       => PostingRuleService::RULE_STUDENT_TRIPS_FEE,
            'title_ar'       => 'رسوم رحلات',
            'title_en'       => 'Trips Fees',
            'description_ar' => 'تحصيل رسوم الرحلات للطلاب: مدين ذمم الطلاب ودائن إيراد رسوم الرحلات.',
            'description_en' => 'Collects student trips fees: debits the student receivable and credits trips fee revenue.',
            'debit_code'     => '1113111001',
            'credit_code'    => '4112211001',
            'sort_order'     => 7,
        ],
        [
            'rule_key'       => PostingRuleService::RULE_STUDENT_WINTER_CLUB_FEE,
            'title_ar'       => 'رسوم نادي شتوي',
            'title_en'       => 'Winter Club Fees',
            'description_ar' => 'تحصيل رسوم النادي الشتوي: مدين ذمم الطلاب ودائن إيراد النادي الشتوي.',
            'description_en' => 'Collects winter club fees: debits the student receivable and credits winter club revenue.',
            'debit_code'     => '1113111001',
            'credit_code'    => '4112271003',
            'sort_order'     => 8,
        ],
        [
            'rule_key'       => PostingRuleService::RULE_STUDENT_SUMMER_CLUB_FEE,
            'title_ar'       => 'رسوم نادي صيفي',
            'title_en'       => 'Summer Club Fees',
            'description_ar' => 'تحصيل رسوم النادي الصيفي: مدين ذمم الطلاب ودائن إيراد النادي الصيفي.',
            'description_en' => 'Collects summer club fees: debits the student receivable and credits summer club revenue.',
            'debit_code'     => '1113111001',
            'credit_code'    => '4112271009',
            'sort_order'     => 9,
        ],
        [
            'rule_key'       => PostingRuleService::RULE_STUDENT_RAMADAN_CLUB_FEE,
            'title_ar'       => 'رسوم نادي رمضاني',
            'title_en'       => 'Ramadan Club Fees',
            'description_ar' => 'تحصيل رسوم النادي الرمضاني: مدين ذمم الطلاب ودائن إيراد النادي الرمضاني.',
            'description_en' => 'Collects Ramadan club fees: debits the student receivable and credits Ramadan club revenue.',
            'debit_code'     => '1113111001',
            'credit_code'    => '4112331002',
            'sort_order'     => 10,
        ],
    ];

    public function run(): void
    {
        $entities = Entity::query()->orderBy('id')->get();

        foreach ($entities as $entity) {
            // Remove the obsolete duplicate installment rule
            PostingRule::where('entity_id', $entity->id)
                ->where('rule_key', PostingRuleService::RULE_STUDENT_FEE_INSTALLMENT)
                ->delete();

            $journal = Journal::where('entity_id', $entity->id)
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN code = 'GJ' THEN 0 WHEN type = ? THEN 1 ELSE 2 END", [
                    JournalType::GENERAL->value,
                ])
                ->first();

            $codes = collect($this->rules)
                ->flatMap(fn ($r) => [$r['debit_code'], $r['credit_code']])
                ->unique()
                ->values()
                ->all();

            $accountsByCode = Account::where('entity_id', $entity->id)
                ->whereIn('code', $codes)
                ->where('is_group', false)
                ->pluck('id', 'code');

            foreach ($this->rules as $rule) {
                $existing = PostingRule::where('entity_id', $entity->id)
                    ->where('rule_key', $rule['rule_key'])
                    ->first();

                $debitId  = $accountsByCode[$rule['debit_code']] ?? null;
                $creditId = $accountsByCode[$rule['credit_code']] ?? null;

                if ($existing) {
                    $existing->update([
                        'module'            => PostingRuleService::MODULE_STUDENTS,
                        'title_ar'          => $rule['title_ar'],
                        'title_en'          => $rule['title_en'],
                        'description_ar'    => $rule['description_ar'],
                        'description_en'    => $rule['description_en'],
                        'debit_account_id'  => $existing->debit_account_id ?: $debitId,
                        'credit_account_id' => $existing->credit_account_id ?: $creditId,
                        'journal_id'        => $existing->journal_id ?: $journal?->id,
                        'sort_order'        => $rule['sort_order'],
                    ]);
                } else {
                    PostingRule::create([
                        'entity_id'         => $entity->id,
                        'module'            => PostingRuleService::MODULE_STUDENTS,
                        'rule_key'          => $rule['rule_key'],
                        'title_ar'          => $rule['title_ar'],
                        'title_en'          => $rule['title_en'],
                        'description_ar'    => $rule['description_ar'],
                        'description_en'    => $rule['description_en'],
                        'debit_account_id'  => $debitId,
                        'credit_account_id' => $creditId,
                        'journal_id'        => $journal?->id,
                        'auto_post'         => true,
                        'is_active'         => true,
                        'sort_order'        => $rule['sort_order'],
                    ]);
                }
            }

            // Place activities & packages below the unified fee rules
            PostingRule::where('entity_id', $entity->id)
                ->where('rule_key', PostingRuleService::RULE_ACTIVITY_SUBSCRIPTION)
                ->update(['sort_order' => 11]);

            PostingRule::where('entity_id', $entity->id)
                ->where('rule_key', PostingRuleService::RULE_PACKAGE_SUBSCRIPTION)
                ->update(['sort_order' => 12]);

            if ($this->command) {
                $this->command->info("Seeded student fee posting rules for entity #{$entity->id} ({$entity->code}).");
            }
        }
    }
}
