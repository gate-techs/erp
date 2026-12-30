<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Exceptions\PostingRuleException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Repositories\Contracts\PostingRuleRepositoryInterface;

class PostingRuleService
{
    //--------------------------------------------------
    // Purchase rules (existing)
    //--------------------------------------------------
    public const RULE_PURCHASE_CREDIT = 'purchase_credit';
    public const RULE_PURCHASE_CASH = 'purchase_cash';
    public const RULE_PURCHASE_DISCOUNT = 'purchase_discount';
    public const RULE_SUPPLIER_PAYMENT = 'supplier_payment';

    //--------------------------------------------------
    // Students & collections rules
    //--------------------------------------------------
    public const RULE_STUDENT_FEE_FULL = 'student_fee_full';
    public const RULE_STUDENT_FEE_INSTALLMENT = 'student_fee_installment';
    public const RULE_STUDENT_REGISTRATION_FEE = 'student_registration_fee';
    public const RULE_STUDENT_TRIPS_FEE = 'student_trips_fee';
    public const RULE_STUDENT_WINTER_CLUB_FEE = 'student_winter_club_fee';
    public const RULE_STUDENT_SUMMER_CLUB_FEE = 'student_summer_club_fee';
    public const RULE_STUDENT_RAMADAN_CLUB_FEE = 'student_ramadan_club_fee';
    public const RULE_ACTIVITY_SUBSCRIPTION = 'activity_subscription';
    public const RULE_PACKAGE_SUBSCRIPTION = 'package_subscription';

    //--------------------------------------------------
    // Store rules
    //--------------------------------------------------
    public const RULE_PRODUCT_ORDER_SALE = 'product_order_sale';
    public const RULE_PRODUCT_ORDER_COGS = 'product_order_cogs';

    //--------------------------------------------------
    // Sales invoice rules
    //--------------------------------------------------
    public const RULE_SALES_INVOICE = 'sales_invoice';
    public const RULE_SALES_INVOICE_COST = 'sales_invoice_cost';

    //--------------------------------------------------
    // Stock rules
    //--------------------------------------------------
    public const RULE_STOCK_ISSUE = 'stock_issue';
    public const RULE_STOCK_TRANSFER = 'stock_transfer';
    public const RULE_STOCK_SHORTAGE = 'stock_shortage';
    public const RULE_STOCK_SURPLUS = 'stock_surplus';
    public const RULE_STOCK_OPENING = 'stock_opening';

    //--------------------------------------------------
    // Year-end closing
    //--------------------------------------------------
    public const RULE_FISCAL_YEAR_CLOSING = 'fiscal_year_closing';

    public const MODULE_PURCHASES = 'purchases';
    public const MODULE_SALES = 'sales';
    public const MODULE_INVENTORY = 'inventory';
    public const MODULE_STUDENTS = 'students';
    public const MODULE_STORE = 'store';
    public const MODULE_CLOSING = 'closing';

    public const MODULE_LABELS = [
        self::MODULE_PURCHASES => 'المشتريات والموردون',
        self::MODULE_SALES => 'المبيعات',
        self::MODULE_INVENTORY => 'حركة المخزون والجرد',
        self::MODULE_STUDENTS => 'الطلاب والتحصيل',
        self::MODULE_STORE => 'المتجر',
        self::MODULE_CLOSING => 'الإقفال والسنة المالية',
    ];

    /**
     * Sides a stock rule cannot do without. The inventory side comes from the warehouse, so there
     * it is optional; every other rule needs both sides.
     */
    protected const REQUIRED_SIDES = [
        self::RULE_SALES_INVOICE_COST => ['debit'],
        self::RULE_STOCK_ISSUE => ['debit'],
        self::RULE_STOCK_TRANSFER => [],
        self::RULE_STOCK_SHORTAGE => ['debit'],
        self::RULE_STOCK_SURPLUS => ['credit'],
        self::RULE_STOCK_OPENING => ['credit'],
    ];

    /** Journal proposed for the stock rules, by its code. */
    protected const SUGGESTED_STOCK_JOURNAL = 'STK';

    /** Journal proposed for the sales invoices, by its code. */
    protected const SUGGESTED_SALES_JOURNAL = 'INV';

    /**
     * Chart codes proposed as a starting point for the new rules.
     *
     * Nothing here is written to the rule automatically: the accountant picks
     * the accounts himself. The map only powers the "fill suggestions" button
     * and the hint shown under each empty select.
     */
    protected const SUGGESTED_CODES = [
        self::RULE_STUDENT_FEE_FULL => ['debit' => '1113111001', 'credit' => '4111111001'],
        self::RULE_STUDENT_REGISTRATION_FEE => ['debit' => '1113111001', 'credit' => '4111121001'],
        self::RULE_STUDENT_TRIPS_FEE => ['debit' => '1113111001', 'credit' => '4112211001'],
        self::RULE_STUDENT_WINTER_CLUB_FEE => ['debit' => '1113111001', 'credit' => '4112271003'],
        self::RULE_STUDENT_SUMMER_CLUB_FEE => ['debit' => '1113111001', 'credit' => '4112271009'],
        self::RULE_STUDENT_RAMADAN_CLUB_FEE => ['debit' => '1113111001', 'credit' => '4112331002'],
        self::RULE_ACTIVITY_SUBSCRIPTION => ['debit' => '11040101', 'credit' => '41020101'],
        self::RULE_PACKAGE_SUBSCRIPTION => ['debit' => '11040101', 'credit' => '410301'],
        self::RULE_PRODUCT_ORDER_SALE => ['debit' => '11040101', 'credit' => '41020201'],
        self::RULE_PRODUCT_ORDER_COGS => ['debit' => null, 'credit' => '11080101'],
        self::RULE_SALES_INVOICE => ['debit' => '1113111001', 'credit' => '4112111001'],
        self::RULE_SALES_INVOICE_COST => ['debit' => '4112121001', 'credit' => null],
        self::RULE_STOCK_ISSUE => ['debit' => '5211151005', 'credit' => null],
        self::RULE_STOCK_TRANSFER => ['debit' => null, 'credit' => null],
        self::RULE_STOCK_SHORTAGE => ['debit' => '1114151001', 'credit' => null],
        self::RULE_STOCK_SURPLUS => ['debit' => null, 'credit' => '1114151001'],
        self::RULE_STOCK_OPENING => ['debit' => null, 'credit' => '1114151001'],
    ];

    public function __construct(
        protected PostingRuleRepositoryInterface $repository
    ) {}

    public function getRulesForEntity(int $entityId, ?string $module = self::MODULE_PURCHASES): Collection
    {
        $this->ensureDefaultRulesForEntity($entityId);

        return $this->repository->getForEntity($entityId, $module);
    }

    /**
     * All rules for the entity, grouped per module, ready for the settings screen.
     *
     * @return array<string, array{module: string, title: string, rules: Collection, incomplete: int}>
     */
    public function getRulesGroupedForEntity(int $entityId): array
    {
        $this->ensureDefaultRulesForEntity($entityId);

        $all = $this->repository->getForEntity($entityId);
        $groups = [];

        foreach (self::MODULE_LABELS as $module => $title) {
            $rules = $all->where('module', $module)->values();

            if ($rules->isEmpty()) {
                continue;
            }

            $groups[$module] = [
                'module' => $module,
                'title' => $title,
                'rules' => $rules,
                'incomplete' => $rules->filter(fn (PostingRule $rule) => $this->isIncomplete($rule))->count(),
            ];
        }

        // Never hide a rule stored under a module we do not know about.
        foreach ($all->groupBy('module') as $module => $rules) {
            if (isset($groups[$module])) {
                continue;
            }

            $groups[$module] = [
                'module' => $module,
                'title' => (string) $module,
                'rules' => $rules->values(),
                'incomplete' => $rules->filter(fn (PostingRule $rule) => $this->isIncomplete($rule))->count(),
            ];
        }

        return $groups;
    }

    public function getRule(int $entityId, string $ruleKey): ?PostingRule
    {
        $this->ensureDefaultRulesForEntity($entityId);

        return $this->repository->findByKey($entityId, $ruleKey);
    }

    /**
     * Return the rule that must drive a posting, or refuse with a message the
     * accountant can act on. This is the single gate every automatic posting
     * goes through, so no account code is ever hardcoded at the call site.
     *
     * @param string[] $sides the sides the operation takes from the rule
     */
    public function requireRule(int $entityId, string $ruleKey, array $sides = ['debit', 'credit']): PostingRule
    {
        $rule = $this->getRule($entityId, $ruleKey);
        $title = $rule?->title_ar ?: (self::ruleTitles()[$ruleKey] ?? $ruleKey);

        if (!$rule) {
            throw PostingRuleException::missing($ruleKey, $title);
        }

        if (!$rule->is_active) {
            throw PostingRuleException::inactive($ruleKey, $title);
        }

        $missing = [];
        if (in_array('debit', $sides, true) && !$rule->debit_account_id) {
            $missing[] = __('الحساب المدين');
        }
        if (in_array('credit', $sides, true) && !$rule->credit_account_id) {
            $missing[] = __('الحساب الدائن');
        }
        if (!$rule->journal_id) {
            $missing[] = __('دفتر اليومية');
        }

        if (!empty($missing)) {
            throw PostingRuleException::incomplete($ruleKey, $title, $missing);
        }

        return $rule;
    }

    /**
     * The closing rule only needs the retained earnings account (credit side)
     * and a journal: the debit side is optional and defaults to the same
     * account when the year ends with a loss.
     */
    public function requireClosingRule(int $entityId): PostingRule
    {
        $ruleKey = self::RULE_FISCAL_YEAR_CLOSING;
        $rule = $this->getRule($entityId, $ruleKey);
        $title = $rule?->title_ar ?: (self::ruleTitles()[$ruleKey] ?? $ruleKey);

        if (!$rule) {
            throw PostingRuleException::missing($ruleKey, $title);
        }

        if (!$rule->is_active) {
            throw PostingRuleException::inactive($ruleKey, $title);
        }

        $missing = [];
        if (!$rule->credit_account_id) {
            $missing[] = __('حساب الأرباح المحتجزة (الطرف الدائن)');
        }
        if (!$rule->journal_id) {
            $missing[] = __('دفتر اليومية');
        }

        if (!empty($missing)) {
            throw PostingRuleException::incomplete($ruleKey, $title, $missing);
        }

        return $rule;
    }

    public function isIncomplete(PostingRule $rule): bool
    {
        $sides = self::REQUIRED_SIDES[$rule->rule_key] ?? ['debit', 'credit'];

        return !$rule->journal_id || array_filter($sides, fn (string $side) => !$rule->{"{$side}_account_id"}) !== [];
    }

    /**
     * Suggested routing for the new rules, resolved against the entity chart.
     *
     * @return array<string, array{debit: int|null, credit: int|null, journal: int|null}>
     */
    public function suggestedRouting(int $entityId): array
    {
        $codes = [];
        foreach (self::SUGGESTED_CODES as $map) {
            foreach ($map as $code) {
                if ($code) {
                    $codes[$code] = true;
                }
            }
        }

        // Only real posting accounts may be proposed: a group header or a
        // deprecated account would be rejected by the journal entry validator.
        $accounts = Account::where('entity_id', $entityId)
            ->whereIn('code', array_keys($codes))
            ->posting()
            ->active()
            ->where('is_group', false)
            ->pluck('id', 'code');

        $journal = Journal::where('entity_id', $entityId)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = ? THEN 0 WHEN type = ? THEN 1 ELSE 2 END", [
                JournalType::SALE->value,
                JournalType::GENERAL->value,
            ])
            ->orderBy('id')
            ->first();

        $stockJournalId = Journal::where('entity_id', $entityId)
            ->where('is_active', true)
            ->where('type', JournalType::GENERAL->value)
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [self::SUGGESTED_STOCK_JOURNAL])
            ->orderBy('id')
            ->value('id');

        $salesJournalId = Journal::where('entity_id', $entityId)
            ->where('is_active', true)
            ->where('type', JournalType::SALE->value)
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [self::SUGGESTED_SALES_JOURNAL])
            ->value('id') ?? $journal?->id;

        $suggestions = [];
        foreach (self::SUGGESTED_CODES as $ruleKey => $map) {
            $suggestions[$ruleKey] = [
                'debit' => $map['debit'] ? ($accounts[$map['debit']] ?? null) : null,
                'credit' => $map['credit'] ? ($accounts[$map['credit']] ?? null) : null,
                'journal' => match (true) {
                    in_array($ruleKey, [self::RULE_SALES_INVOICE, self::RULE_SALES_INVOICE_COST], true) => $salesJournalId,
                    isset(self::REQUIRED_SIDES[$ruleKey]) => $stockJournalId,
                    default => $journal?->id,
                },
            ];
        }

        return $suggestions;
    }

    /**
     * Gives rules the suggested accounts and journal where they have none. What the accountant chose stays.
     *
     * @param string[] $ruleKeys
     */
    public function fillEmptySides(int $entityId, array $ruleKeys): void
    {
        $suggestions = $this->suggestedRouting($entityId);

        foreach ($ruleKeys as $ruleKey) {
            $rule = $this->getRule($entityId, $ruleKey);
            $this->repository->updateRule($rule, [
                'debit_account_id' => $rule->debit_account_id ?? $suggestions[$ruleKey]['debit'],
                'credit_account_id' => $rule->credit_account_id ?? $suggestions[$ruleKey]['credit'],
                'journal_id' => $rule->journal_id ?? $suggestions[$ruleKey]['journal'],
            ]);
        }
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

                $commissionType = in_array($data['commission_type'] ?? 'none', ['none', 'fixed', 'percentage'], true)
                    ? ($data['commission_type'] ?? 'none')
                    : 'none';
                $commissionAccountId = !empty($data['commission_account_id']) ? (int) $data['commission_account_id'] : null;
                $commissionValue = ($commissionType !== 'none' && $commissionAccountId)
                    ? max(0, (float) ($data['commission_value'] ?? 0))
                    : 0.0;

                if ($commissionType === 'none' || !$commissionAccountId) {
                    $commissionType = 'none';
                    $commissionValue = 0.0;
                }

                $this->repository->updateRule($rule, [
                    'debit_account_id' => !empty($data['debit_account_id']) ? (int) $data['debit_account_id'] : null,
                    'credit_account_id' => !empty($data['credit_account_id']) ? (int) $data['credit_account_id'] : null,
                    'commission_account_id' => $commissionAccountId,
                    'commission_type' => $commissionType,
                    'commission_value' => $commissionValue,
                    'journal_id' => !empty($data['journal_id']) ? (int) $data['journal_id'] : null,
                    'auto_post' => !empty($data['auto_post']),
                    'is_active' => !empty($data['is_active']),
                    'updated_by' => $userId ?? auth()->id(),
                ]);
            }
        });
    }

    /**
     * Arabic titles per rule key, usable even before the rule row exists.
     *
     * @return array<string, string>
     */
    public static function ruleTitles(): array
    {
        return [
            self::RULE_PURCHASE_CREDIT => 'فاتورة شراء بضاعة - آجل (استحقاق الموردين)',
            self::RULE_PURCHASE_CASH => 'فاتورة شراء بضاعة - نقدي',
            self::RULE_PURCHASE_DISCOUNT => 'خصم مكتسب وتخفيضات من موردي البضاعة',
            self::RULE_SUPPLIER_PAYMENT => 'سداد مستحقات الموردين',
            self::RULE_STUDENT_FEE_FULL => 'الرسوم الدراسية',
            self::RULE_STUDENT_REGISTRATION_FEE => 'رسوم التسجيل',
            self::RULE_STUDENT_TRIPS_FEE => 'رسوم رحلات',
            self::RULE_STUDENT_WINTER_CLUB_FEE => 'رسوم نادي شتوي',
            self::RULE_STUDENT_SUMMER_CLUB_FEE => 'رسوم نادي صيفي',
            self::RULE_STUDENT_RAMADAN_CLUB_FEE => 'رسوم نادي رمضاني',
            self::RULE_ACTIVITY_SUBSCRIPTION => 'اشتراك نشاط',
            self::RULE_PACKAGE_SUBSCRIPTION => 'اشتراك باقة',
            self::RULE_PRODUCT_ORDER_SALE => 'طلب شراء منتج - إيراد',
            self::RULE_PRODUCT_ORDER_COGS => 'طلب شراء منتج - تكلفة المبيعات',
            self::RULE_SALES_INVOICE => 'فاتورة مبيعات',
            self::RULE_SALES_INVOICE_COST => 'تكلفة المبيعات',
            self::RULE_STOCK_ISSUE => 'صرف مخزون',
            self::RULE_STOCK_TRANSFER => 'تحويل بين المخازن',
            self::RULE_STOCK_SHORTAGE => 'عجز الجرد',
            self::RULE_STOCK_SURPLUS => 'زيادة الجرد',
            self::RULE_STOCK_OPENING => 'جرد افتتاحي',
            self::RULE_FISCAL_YEAR_CLOSING => 'إقفال السنة المالية',
        ];
    }

    public function ensureDefaultRulesForEntity(int $entityId): void
    {
        $accountsByCode = Account::where('entity_id', $entityId)
            ->whereIn('code', ['11080101', '21010101', '11010101', '410301'])
            ->posting()
            ->active()
            ->where('is_group', false)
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
                'module' => self::MODULE_PURCHASES,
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
                'module' => self::MODULE_PURCHASES,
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
                'module' => self::MODULE_PURCHASES,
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
                'module' => self::MODULE_PURCHASES,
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

            //--------------------------------------------------
            // Students & collections: accounts start empty on purpose.
            // The accountant decides the receivable and revenue accounts;
            // until he does, posting is refused with a clear message.
            //--------------------------------------------------
            [
                'rule_key' => self::RULE_STUDENT_FEE_FULL,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'الرسوم الدراسية',
                'title_en' => 'Tuition Fees',
                'description_ar' => 'تحصيل الرسوم الدراسية (سداد كامل أو قسط): مدين ذمم الطلاب ودائن إيراد الرسوم الدراسية.',
                'description_en' => 'Collects tuition fees (full or installment): debits the student receivable and credits tuition revenue.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'rule_key' => self::RULE_STUDENT_REGISTRATION_FEE,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'رسوم التسجيل',
                'title_en' => 'Registration Fees',
                'description_ar' => 'تحصيل رسوم التسجيل للطلاب: مدين ذمم الطلاب ودائن إيراد رسوم التسجيل.',
                'description_en' => 'Collects student registration fees: debits the student receivable and credits registration fee revenue.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 6,
            ],
            [
                'rule_key' => self::RULE_STUDENT_TRIPS_FEE,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'رسوم رحلات',
                'title_en' => 'Trips Fees',
                'description_ar' => 'تحصيل رسوم الرحلات للطلاب: مدين ذمم الطلاب ودائن إيراد رسوم الرحلات.',
                'description_en' => 'Collects student trips fees: debits the student receivable and credits trips fee revenue.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 7,
            ],
            [
                'rule_key' => self::RULE_STUDENT_WINTER_CLUB_FEE,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'رسوم نادي شتوي',
                'title_en' => 'Winter Club Fees',
                'description_ar' => 'تحصيل رسوم النادي الشتوي: مدين ذمم الطلاب ودائن إيراد النادي الشتوي.',
                'description_en' => 'Collects winter club fees: debits the student receivable and credits winter club revenue.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 8,
            ],
            [
                'rule_key' => self::RULE_STUDENT_SUMMER_CLUB_FEE,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'رسوم نادي صيفي',
                'title_en' => 'Summer Club Fees',
                'description_ar' => 'تحصيل رسوم النادي الصيفي: مدين ذمم الطلاب ودائن إيراد النادي الصيفي.',
                'description_en' => 'Collects summer club fees: debits the student receivable and credits summer club revenue.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 9,
            ],
            [
                'rule_key' => self::RULE_STUDENT_RAMADAN_CLUB_FEE,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'رسوم نادي رمضاني',
                'title_en' => 'Ramadan Club Fees',
                'description_ar' => 'تحصيل رسوم النادي الرمضاني: مدين ذمم الطلاب ودائن إيراد النادي الرمضاني.',
                'description_en' => 'Collects Ramadan club fees: debits the student receivable and credits Ramadan club revenue.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 10,
            ],
            [
                'rule_key' => self::RULE_ACTIVITY_SUBSCRIPTION,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'اشتراك نشاط',
                'title_en' => 'Activity Subscription',
                'description_ar' => 'تحصيل اشتراك نشاط لطالب: مدين ذمم الطلاب ودائن إيراد الأنشطة. لم تُحدد الحسابات بعد.',
                'description_en' => 'Activity subscription collection: debits the student receivable and credits activity revenue. Accounts not set yet.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 11,
            ],
            [
                'rule_key' => self::RULE_PACKAGE_SUBSCRIPTION,
                'module' => self::MODULE_STUDENTS,
                'title_ar' => 'اشتراك باقة',
                'title_en' => 'Package Subscription',
                'description_ar' => 'تحصيل اشتراك باقة لطالب: مدين ذمم الطلاب ودائن إيراد الباقات. لم تُحدد الحسابات بعد.',
                'description_en' => 'Package subscription collection: debits the student receivable and credits package revenue. Accounts not set yet.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 12,
            ],
            [
                'rule_key' => self::RULE_PRODUCT_ORDER_SALE,
                'module' => self::MODULE_STORE,
                'title_ar' => 'طلب شراء منتج - إيراد',
                'title_en' => 'Product Order - Revenue',
                'description_ar' => 'بيع منتج من المتجر: مدين ذمم ولي الأمر/الطالب ودائن إيراد مبيعات المنتجات. لم تُحدد الحسابات بعد.',
                'description_en' => 'Store product sale: debits the customer receivable and credits product sales revenue. Accounts not set yet.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 9,
            ],
            [
                'rule_key' => self::RULE_PRODUCT_ORDER_COGS,
                'module' => self::MODULE_STORE,
                'title_ar' => 'طلب شراء منتج - تكلفة المبيعات',
                'title_en' => 'Product Order - Cost of Goods Sold',
                'description_ar' => 'إخراج تكلفة المنتجات من المخزون: مدين تكلفة المبيعات ودائن المخزون. لم تُحدد الحسابات بعد، وشجرة الحسابات الحالية لا تحتوي حساب تكلفة مبيعات.',
                'description_en' => 'Moves the product cost out of inventory: debits cost of goods sold and credits inventory. Accounts not set yet.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 10,
            ],
            [
                'rule_key' => self::RULE_FISCAL_YEAR_CLOSING,
                'module' => self::MODULE_CLOSING,
                'title_ar' => 'إقفال السنة المالية',
                'title_en' => 'Fiscal Year Closing',
                'description_ar' => 'قيد الإقفال: تُصفّر أرصدة الإيرادات والمصروفات ويُحوّل الصافي إلى الأرباح المحتجزة. الحساب الدائن: يُقفل إليه صافي الربح. الحساب المدين: يُقفل إليه صافي الخسارة (اتركه فاضي لو نفس الحساب). لم تُحدد الحسابات بعد.',
                'description_en' => 'Closing entry: zeroes revenue and expense balances and moves the net to retained earnings. Credit side receives the profit; debit side receives the loss (leave empty when it is the same account). Accounts not set yet.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 11,
            ],

            //--------------------------------------------------
            // Stock: the inventory account is the one of the warehouse. The rest starts empty,
            // and posting is refused with a clear message until the accountant decides.
            //--------------------------------------------------
            [
                'rule_key' => self::RULE_SALES_INVOICE,
                'module' => self::MODULE_SALES,
                'title_ar' => 'فاتورة مبيعات',
                'title_en' => 'Sales Invoice',
                'description_ar' => 'مدين حساب العملاء ودائن إيراد المبيعات. الدائن هنا يُستخدم لو السطر وتصنيف الصنف ليس لهم حساب إيراد.',
                'description_en' => 'Debits the customers and credits the sales income. The credit account here is used when the line and the item category have none.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 18,
            ],
            [
                'rule_key' => self::RULE_SALES_INVOICE_COST,
                'module' => self::MODULE_SALES,
                'title_ar' => 'تكلفة المبيعات',
                'title_en' => 'Cost of Sales',
                'description_ar' => 'مدين تكلفة البضاعة المباعة ودائن المخزون، في نفس قيد الفاتورة. المدين هنا يُستخدم لو تصنيف الصنف ليس له حساب تكلفة، والدائن لو المخزن ليس له حساب.',
                'description_en' => 'Debits the cost of what was sold and credits the inventory, in the entry of the invoice. The debit account here is used when the item category has none; the credit account when the warehouse has none.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 19,
            ],
            [
                'rule_key' => self::RULE_STOCK_ISSUE,
                'module' => self::MODULE_INVENTORY,
                'title_ar' => 'صرف مخزون',
                'title_en' => 'Stock Issue',
                'description_ar' => 'مدين مصروف الصرف ودائن المخزون. المدين هنا يُستخدم لو السطر وسبب الصرف وتصنيف الصنف ليس لهم حساب، والدائن لو المخزن ليس له حساب.',
                'description_en' => 'Debits the expense and credits the inventory. The debit account here is used when the line, the issue reason and the item category have none; the credit account when the warehouse has none.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 20,
            ],
            [
                'rule_key' => self::RULE_STOCK_TRANSFER,
                'module' => self::MODULE_INVENTORY,
                'title_ar' => 'تحويل بين المخازن',
                'title_en' => 'Stock Transfer',
                'description_ar' => 'مدين المخزن المستلم ودائن المخزن المرسل. الحسابات هنا تُستخدم فقط للمخزن الذي ليس له حساب.',
                'description_en' => 'Debits the receiving warehouse and credits the sending one. The accounts here are used only for a warehouse that has none.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 21,
            ],
            [
                'rule_key' => self::RULE_STOCK_SHORTAGE,
                'module' => self::MODULE_INVENTORY,
                'title_ar' => 'عجز الجرد',
                'title_en' => 'Stock Count Shortage',
                'description_ar' => 'مدين حساب عجز الجرد ودائن المخزون. الدائن هنا يُستخدم فقط للمخزن الذي ليس له حساب.',
                'description_en' => 'Debits the shortage account and credits the inventory. The credit account here is used only for a warehouse that has none.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 22,
            ],
            [
                'rule_key' => self::RULE_STOCK_SURPLUS,
                'module' => self::MODULE_INVENTORY,
                'title_ar' => 'زيادة الجرد',
                'title_en' => 'Stock Count Surplus',
                'description_ar' => 'مدين المخزون ودائن حساب زيادة الجرد. المدين هنا يُستخدم فقط للمخزن الذي ليس له حساب.',
                'description_en' => 'Debits the inventory and credits the surplus account. The debit account here is used only for a warehouse that has none.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 23,
            ],
            [
                'rule_key' => self::RULE_STOCK_OPENING,
                'module' => self::MODULE_INVENTORY,
                'title_ar' => 'جرد افتتاحي',
                'title_en' => 'Opening Stock Count',
                'description_ar' => 'مدين المخزون ودائن الحساب المقابل للرصيد الافتتاحي. تُستخدم فقط لو اخترت عمل قيد للجرد الافتتاحي.',
                'description_en' => 'Debits the inventory and credits the counterpart of the opening stock. Used only when the opening count makes an entry.',
                'debit_account_id' => null,
                'credit_account_id' => null,
                'journal_id' => null,
                'auto_post' => true,
                'is_active' => true,
                'sort_order' => 24,
            ],
        ];

        foreach ($defaults as $item) {
            $ruleKey = $item['rule_key'];
            unset($item['rule_key']);
            $this->repository->upsertRule($entityId, $ruleKey, $item);
        }
    }
}
