<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Exceptions\PostingRuleException;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;
use RuntimeException;

/**
 * Turns student / parent money movements into journal entries driven only by
 * the routing rules configured on the posting-rules screen.
 *
 * Source of truth is the existing legacy schema (fee_payments, package_orders,
 * product_orders, student_activities); nothing is duplicated into new tables
 * and no account code is written here. Each movement is linked to its entry
 * through the entry reference (FEEPAY-<id>, PKGORD-<id>, PRDORD-<id>), which
 * also makes posting idempotent.
 *
 * A parent can have several children. Every movement resolves its own student,
 * and the receivable line carries that student as its partner, so a payment is
 * never spread over a sibling.
 */
class StudentBillingPostingService
{
    public const TYPE_FEES = 'fees';
    public const TYPE_PACKAGES = 'packages';
    public const TYPE_PRODUCTS = 'products';
    public const TYPE_ACTIVITIES = 'activities';

    public const STATE_READY = 'ready';
    public const STATE_POSTED = 'posted';
    public const STATE_SKIPPED = 'skipped';
    public const STATE_BLOCKED = 'blocked';

    public const FEE_KIND_FULL = 'full';
    public const FEE_KIND_INSTALLMENT = 'installment';

    /** True when the last createEntry() hit the unique index instead of inserting. */
    protected bool $lastEntryWasDuplicate = false;

    public function __construct(
        protected PostingRuleService $postingRules,
        protected JournalEntryService $journalEntries,
        protected VoucherRepositoryInterface $vouchers
    ) {}

    //--------------------------------------------------
    // References (the link between a movement and its entry)
    //--------------------------------------------------

    /** fee_payments.payment_method of rows imported from the old system (already posted there). */
    public const IMPORTED_METHOD = 'Imported';

    /** fee_payments.payment_method of what a receipt voucher paid (the voucher is its entry). */
    public const VOUCHER_METHOD = 'Voucher';

    public function feePaymentReference(int $feePaymentId): string
    {
        return 'FEEPAY-' . $feePaymentId;
    }

    public function packageOrderReference(int $orderId): string
    {
        return 'PKGORD-' . $orderId;
    }

    public function productOrderReference(int $orderId): string
    {
        return 'PRDORD-' . $orderId;
    }

    public function productOrderCogsReference(int $orderId): string
    {
        return 'PRDORD-' . $orderId . '-COGS';
    }

    public function activitySubscriptionReference(int $studentId, ?int $activityId, string $date): string
    {
        return 'ACTSUB-' . $studentId . '-' . ($activityId ?: 0) . '-' . $date;
    }

    //--------------------------------------------------
    // Fee payments (full tuition / installment)
    //--------------------------------------------------

    /**
     * Review one fee payment without writing anything.
     */
    public function evaluateFeePayment(int $entityId, int $feePaymentId, ?string $forcedRuleKey = null): array
    {
        $row = $this->feePaymentRow($feePaymentId);
        $reference = $this->feePaymentReference($feePaymentId);

        if (!$row) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('حركة سداد الرسوم رقم :id غير موجودة في قاعدة البيانات.', ['id' => $feePaymentId]));
        }

        if ($existing = $this->existingEntry($entityId, $reference)) {
            return $this->alreadyPosted(self::TYPE_FEES, $feePaymentId, $reference, $existing, (float) $row->amount);
        }

        if ((int) ($row->is_cancelled ?? 0) === 1) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id,
                __('حركة السداد ملغاة، ولن تُرحّل.'));
        }

        if ((int) ($row->is_refunded ?? 0) === 1) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id,
                __('حركة السداد مُستردة، ولن تُرحّل.'));
        }

        // Payments imported from the old system are already in the books through the imported journal
        // (receipt vouchers); posting them again would count the same money twice.
        if (strcasecmp((string) ($row->payment_method ?? ''), self::IMPORTED_METHOD) === 0) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id ?? null,
                __('حركة سداد مستوردة من النظام القديم وقيدها موجود بالفعل، ولن تُرحّل.'));
        }

        if (strcasecmp((string) ($row->payment_method ?? ''), self::VOUCHER_METHOD) === 0) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id ?? null,
                __('حركة سداد مسجلة بسند قبض وقيدها موجود بالفعل، ولن تُرحّل.'));
        }

        if (!$this->isPaidRow($row)) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id,
                __('حركة السداد لم تُدفع بعد (حالتها: :status).', ['status' => $row->payment_status ?: '—']));
        }

        if (empty($row->student_id)) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('حركة السداد رقم :id غير مرتبطة بطالب، فلا يمكن تحديد الذمة المدينة.', ['id' => $feePaymentId]));
        }

        $amount = round((float) $row->amount, 3);
        if ($amount <= 0) {
            return $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id,
                __('قيمة حركة السداد صفر، ولا يمكن ترحيلها.'));
        }

        $kind = $this->feePaymentKind($row, $forcedRuleKey);
        $ruleKey = ($forcedRuleKey && $forcedRuleKey !== PostingRuleService::RULE_STUDENT_FEE_INSTALLMENT)
            ? $forcedRuleKey
            : PostingRuleService::RULE_STUDENT_FEE_FULL;

        $studentName = $this->studentName((int) $row->student_id);
        $date = $this->normalizeDate($row->payment_date);

        $evaluation = $this->result(self::TYPE_FEES, $feePaymentId, $reference, self::STATE_READY, $amount, $ruleKey, $row->student_id, null, [
            'kind' => $kind,
            'entry_date' => $date,
            'student_name' => $studentName,
            'payer_user_id' => $row->payer_user_id,
        ]);

        return $this->attachRule($evaluation, $entityId);
    }

    public function postFeePayment(int $entityId, int $feePaymentId, ?int $userId = null, ?string $forcedRuleKey = null): array
    {
        $evaluation = $this->evaluateFeePayment($entityId, $feePaymentId, $forcedRuleKey);

        if ($evaluation['state'] === self::STATE_BLOCKED) {
            throw new PostingRuleException((string) $evaluation['message']);
        }

        if ($evaluation['state'] !== self::STATE_READY) {
            return $evaluation;
        }

        /** @var PostingRule $rule */
        $rule = $evaluation['rule'];
        $studentName = $evaluation['student_name'] ?: ('#' . $evaluation['student_id']);
        $kindLabel = $evaluation['kind'] === self::FEE_KIND_FULL ? __('سداد كامل') : __('سداد قسط');

        $narration = __('تحصيل رسوم دراسية — :kind — الطالب: :student — حركة رقم :id', [
            'kind' => $kindLabel,
            'student' => $studentName,
            'id' => $feePaymentId,
        ]);

        $entry = $this->createEntry($rule, [
            'entry_date' => $evaluation['entry_date'],
            'reference' => $evaluation['reference'],
            'entry_type' => JournalEntryType::RECEIPT->value,
            'narration' => $narration,
            'amount' => $evaluation['amount'],
            'partner' => [
                'id' => (int) $evaluation['student_id'],
                'type' => 'student',
                'name' => $studentName,
            ],
        ], $userId);

        if ($this->lastEntryWasDuplicate) {
            return $this->alreadyPosted(self::TYPE_FEES, $feePaymentId, (string) $evaluation['reference'], $entry, (float) $evaluation['amount']);
        }

        $evaluation['state'] = self::STATE_POSTED;
        $evaluation['entry'] = $entry;
        unset($evaluation['rule']);

        return $evaluation;
    }

    //--------------------------------------------------
    // Package subscriptions
    //--------------------------------------------------

    public function evaluatePackageOrder(int $entityId, int $orderId): array
    {
        $row = $this->packageOrderRow($orderId);
        $reference = $this->packageOrderReference($orderId);

        if (!$row) {
            return $this->result(self::TYPE_PACKAGES, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('طلب الباقة رقم :id غير موجود في قاعدة البيانات.', ['id' => $orderId]));
        }

        if ($existing = $this->existingEntry($entityId, $reference)) {
            return $this->alreadyPosted(self::TYPE_PACKAGES, $orderId, $reference, $existing, (float) $row->total_price);
        }

        if ((int) ($row->paid ?? 0) !== 1) {
            return $this->result(self::TYPE_PACKAGES, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id,
                __('طلب الباقة لم يُدفع بعد.'));
        }

        if (empty($row->student_id)) {
            return $this->result(self::TYPE_PACKAGES, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('طلب الباقة رقم :id غير مرتبط بطالب، فلا يمكن تحديد الذمة المدينة.', ['id' => $orderId]));
        }

        $amount = round((float) $row->total_price, 3);
        if ($amount <= 0) {
            $amount = round((float) $row->price - (float) $row->discount, 3);
        }
        if ($amount <= 0) {
            $amount = round((float) ($row->package_total ?? 0), 3);
        }
        if ($amount <= 0) {
            return $this->result(self::TYPE_PACKAGES, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, $row->student_id,
                __('قيمة طلب الباقة صفر، ولا يمكن ترحيله.'));
        }

        $evaluation = $this->result(self::TYPE_PACKAGES, $orderId, $reference, self::STATE_READY, $amount,
            PostingRuleService::RULE_PACKAGE_SUBSCRIPTION, $row->student_id, null, [
                'entry_date' => $this->normalizeDate($row->date ?? $row->created_at ?? null),
                'student_name' => $this->studentName((int) $row->student_id),
                'payer_user_id' => $row->payer_user_id ?? null,
            ]);

        return $this->attachRule($evaluation, $entityId);
    }

    public function postPackageOrder(int $entityId, int $orderId, ?int $userId = null): array
    {
        $evaluation = $this->evaluatePackageOrder($entityId, $orderId);

        if ($evaluation['state'] === self::STATE_BLOCKED) {
            throw new PostingRuleException((string) $evaluation['message']);
        }

        if ($evaluation['state'] !== self::STATE_READY) {
            return $evaluation;
        }

        /** @var PostingRule $rule */
        $rule = $evaluation['rule'];
        $studentName = $evaluation['student_name'] ?: ('#' . $evaluation['student_id']);

        $narration = __('تحصيل اشتراك باقة — الطالب: :student — طلب رقم :id', [
            'student' => $studentName,
            'id' => $orderId,
        ]);

        $entry = $this->createEntry($rule, [
            'entry_date' => $evaluation['entry_date'],
            'reference' => $evaluation['reference'],
            'entry_type' => JournalEntryType::RECEIPT->value,
            'narration' => $narration,
            'amount' => $evaluation['amount'],
            'partner' => [
                'id' => (int) $evaluation['student_id'],
                'type' => 'student',
                'name' => $studentName,
            ],
        ], $userId);

        if ($this->lastEntryWasDuplicate) {
            return $this->alreadyPosted(self::TYPE_PACKAGES, $orderId, (string) $evaluation['reference'], $entry, (float) $evaluation['amount']);
        }

        $evaluation['state'] = self::STATE_POSTED;
        $evaluation['entry'] = $entry;
        unset($evaluation['rule']);

        return $evaluation;
    }

    //--------------------------------------------------
    // Product orders (revenue + stock out + cost of goods)
    //--------------------------------------------------

    public function evaluateProductOrder(int $entityId, int $orderId): array
    {
        $row = $this->productOrderRow($orderId);
        $reference = $this->productOrderReference($orderId);

        if (!$row) {
            return $this->result(self::TYPE_PRODUCTS, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('طلب المنتجات رقم :id غير موجود في قاعدة البيانات.', ['id' => $orderId]));
        }

        $saleEntry = $this->existingEntry($entityId, $reference);
        if ($saleEntry) {
            $evaluation = $this->alreadyPosted(self::TYPE_PRODUCTS, $orderId, $reference, $saleEntry, (float) $row->total_price);
            $evaluation['cogs_entry'] = $this->existingEntry($entityId, $this->productOrderCogsReference($orderId));

            return $evaluation;
        }

        if ((int) ($row->paid ?? 0) !== 1) {
            return $this->result(self::TYPE_PRODUCTS, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('طلب المنتجات لم يُدفع بعد.'));
        }

        $items = $this->productOrderItems($orderId);
        if (empty($items)) {
            return $this->result(self::TYPE_PRODUCTS, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('طلب المنتجات رقم :id لا يحتوي على بنود.', ['id' => $orderId]));
        }

        $amount = round((float) $row->total_price, 3);
        if ($amount <= 0) {
            $amount = round(array_sum(array_map(fn ($item) => (float) $item->total_price, $items)), 3);
        }
        if ($amount <= 0) {
            return $this->result(self::TYPE_PRODUCTS, $orderId, $reference, self::STATE_SKIPPED, 0.0, null, null,
                __('قيمة طلب المنتجات صفر، ولا يمكن ترحيله.'));
        }

        $evaluation = $this->result(self::TYPE_PRODUCTS, $orderId, $reference, self::STATE_READY, $amount,
            PostingRuleService::RULE_PRODUCT_ORDER_SALE, null, null, [
                'entry_date' => $this->productOrderDate($row),
                'items' => $items,
                'payer_user_id' => $row->user_id,
                'payer_name' => $this->userName($row->user_id),
            ]);

        return $this->attachRule($evaluation, $entityId);
    }

    public function postProductOrder(int $entityId, int $orderId, ?int $userId = null): array
    {
        $evaluation = $this->evaluateProductOrder($entityId, $orderId);
        $warnings = [];

        // Sale already posted: only the cost-of-goods side may still be missing.
        if ($evaluation['state'] === self::STATE_POSTED) {
            if (empty($evaluation['cogs_entry'])) {
                $cogs = $this->postProductOrderCogs($entityId, $orderId, $userId);
                $warnings = $cogs['warnings'];
                $evaluation['cogs_entry'] = $cogs['entry'];
            }
            $evaluation['warnings'] = $warnings;

            return $evaluation;
        }

        if ($evaluation['state'] === self::STATE_BLOCKED) {
            throw new PostingRuleException((string) $evaluation['message']);
        }

        if ($evaluation['state'] !== self::STATE_READY) {
            $evaluation['warnings'] = [];

            return $evaluation;
        }

        /** @var PostingRule $rule */
        $rule = $evaluation['rule'];
        $payerName = $evaluation['payer_name'] ?: __('ولي الأمر');

        $narration = __('بيع منتجات من المتجر — طلب رقم :id — :payer', [
            'id' => $orderId,
            'payer' => $payerName,
        ]);

        // Accounting only: the store tables belong to the other system and are
        // never written to. The stock leaves through the inventory account on
        // the cost-of-goods entry below.
        $entry = $this->createEntry($rule, [
            'entry_date' => $evaluation['entry_date'],
            'reference' => $evaluation['reference'],
            'entry_type' => JournalEntryType::SALES_INVOICE->value,
            'narration' => $narration,
            'amount' => $evaluation['amount'],
            'partner' => $evaluation['payer_user_id'] ? [
                'id' => (int) $evaluation['payer_user_id'],
                'type' => 'customer',
                'name' => $evaluation['payer_name'],
            ] : null,
        ], $userId);

        if ($this->lastEntryWasDuplicate) {
            return $this->alreadyPosted(self::TYPE_PRODUCTS, $orderId, (string) $evaluation['reference'], $entry, (float) $evaluation['amount']);
        }

        $evaluation['state'] = self::STATE_POSTED;
        $evaluation['entry'] = $entry;
        unset($evaluation['rule']);

        $cogs = $this->postProductOrderCogs($entityId, $orderId, $userId);
        $evaluation['cogs_entry'] = $cogs['entry'];
        $evaluation['warnings'] = $cogs['warnings'];

        return $evaluation;
    }

    /**
     * Post only the cost-of-goods side of a product order.
     *
     * @return array{entry: JournalEntry|null, warnings: string[]}
     */
    protected function postProductOrderCogs(int $entityId, int $orderId, ?int $userId = null): array
    {
        $warnings = [];

        if ($this->existingEntry($entityId, $this->productOrderCogsReference($orderId))) {
            return ['entry' => null, 'warnings' => $warnings];
        }

        $items = $this->productOrderItems($orderId);
        $missingCost = [];
        $cost = 0.0;

        foreach ($items as $item) {
            $unitCost = (float) ($item->cost_price ?? 0);
            if ($unitCost <= 0) {
                $missingCost[] = $this->productLabel($item);
                continue;
            }
            $cost += $unitCost * (int) $item->quantity;
        }

        if (!empty($missingCost)) {
            $warnings[] = __('تكلفة المبيعات لم تُرحّل: لا يوجد سعر تكلفة للمنتجات (:items). أضف سعر التكلفة ثم أعد تشغيل الأمر لتُرحّل التكلفة وحدها.', [
                'items' => implode('، ', array_unique($missingCost)),
            ]);

            return ['entry' => null, 'warnings' => $warnings];
        }

        $cost = round($cost, 3);
        if ($cost <= 0) {
            return ['entry' => null, 'warnings' => $warnings];
        }

        try {
            $rule = $this->postingRules->requireRule($entityId, PostingRuleService::RULE_PRODUCT_ORDER_COGS);
        } catch (PostingRuleException $e) {
            $warnings[] = __('تكلفة المبيعات لم تُرحّل — :message', ['message' => $e->getMessage()]);

            return ['entry' => null, 'warnings' => $warnings];
        }

        $row = $this->productOrderRow($orderId);
        $narration = __('تكلفة مبيعات طلب المتجر رقم :id', ['id' => $orderId]);

        $entry = $this->createEntry($rule, [
            'entry_date' => $row ? $this->productOrderDate($row) : now()->toDateString(),
            'reference' => $this->productOrderCogsReference($orderId),
            'entry_type' => JournalEntryType::MANUAL->value,
            'narration' => $narration,
            'amount' => $cost,
            'partner' => null,
        ], $userId);

        return ['entry' => $this->lastEntryWasDuplicate ? null : $entry, 'warnings' => $warnings];
    }

    //--------------------------------------------------
    // Activity subscriptions
    //--------------------------------------------------

    /**
     * Post an activity subscription.
     *
     * The legacy schema stores no price for activities, so the amount comes
     * from the caller (the screen or the API that records the subscription).
     *
     * @param array{student_id: int, amount: float|int|string, date?: string, activity_id?: int|null, reference?: string|null, note?: string|null} $data
     */
    public function postActivitySubscription(int $entityId, array $data, ?int $userId = null): array
    {
        $studentId = (int) ($data['student_id'] ?? 0);
        $amount = round((float) ($data['amount'] ?? 0), 3);
        $date = $this->normalizeDate($data['date'] ?? null);
        $activityId = !empty($data['activity_id']) ? (int) $data['activity_id'] : null;

        if ($studentId <= 0) {
            throw new RuntimeException(__('اشتراك النشاط يجب أن يكون مرتبطًا بطالب محدد.'));
        }

        if ($amount <= 0) {
            throw new RuntimeException(__('قيمة اشتراك النشاط يجب أن تكون أكبر من صفر.'));
        }

        $reference = $data['reference'] ?? $this->activitySubscriptionReference($studentId, $activityId, $date);

        if ($existing = $this->existingEntry($entityId, $reference)) {
            return $this->alreadyPosted(self::TYPE_ACTIVITIES, 0, $reference, $existing, $amount);
        }

        $rule = $this->postingRules->requireRule($entityId, PostingRuleService::RULE_ACTIVITY_SUBSCRIPTION);
        $studentName = $this->studentName($studentId) ?: ('#' . $studentId);

        $narration = __('تحصيل اشتراك نشاط — الطالب: :student — تاريخ :date', [
            'student' => $studentName,
            'date' => $date,
        ]);

        if (!empty($data['note'])) {
            $narration .= ' — ' . $data['note'];
        }

        $entry = $this->createEntry($rule, [
            'entry_date' => $date,
            'reference' => $reference,
            'entry_type' => JournalEntryType::RECEIPT->value,
            'narration' => $narration,
            'amount' => $amount,
            'partner' => [
                'id' => $studentId,
                'type' => 'student',
                'name' => $studentName,
            ],
        ], $userId);

        if ($this->lastEntryWasDuplicate) {
            return $this->alreadyPosted(self::TYPE_ACTIVITIES, 0, $reference, $entry, $amount);
        }

        return $this->result(self::TYPE_ACTIVITIES, 0, $reference, self::STATE_POSTED, $amount,
            PostingRuleService::RULE_ACTIVITY_SUBSCRIPTION, $studentId, null, [
                'entry' => $entry,
                'entry_date' => $date,
                'student_name' => $studentName,
            ]);
    }

    //--------------------------------------------------
    // Review list for the console command
    //--------------------------------------------------

    /**
     * Every movement that still needs posting, already evaluated.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pendingMovements(int $entityId, string $type = 'all', ?string $upToDate = null, int $limit = 500): array
    {
        $types = $type === 'all'
            ? [self::TYPE_FEES, self::TYPE_PACKAGES, self::TYPE_PRODUCTS]
            : [$type];

        $out = [];

        foreach ($types as $current) {
            foreach ($this->candidateIds($current, $upToDate, $limit) as $id) {
                $out[] = match ($current) {
                    self::TYPE_FEES => $this->evaluateFeePayment($entityId, (int) $id),
                    self::TYPE_PACKAGES => $this->evaluatePackageOrder($entityId, (int) $id),
                    self::TYPE_PRODUCTS => $this->evaluateProductOrder($entityId, (int) $id),
                    default => null,
                };
            }
        }

        return array_values(array_filter($out));
    }

    /**
     * Counters for the settings screen: how many movements are waiting for a
     * ready rule, how many are blocked by a rule that needs setup, and how many
     * are already posted.
     *
     * @return array{ready: int, blocked: int, skipped: int, posted: int, total: int}
     */
    public function pendingCounts(int $entityId, int $limit = 500): array
    {
        $counts = ['ready' => 0, 'blocked' => 0, 'skipped' => 0, 'posted' => 0, 'total' => 0];

        foreach ($this->pendingMovements($entityId, 'all', null, $limit) as $movement) {
            $counts['total']++;

            switch ($movement['state']) {
                case self::STATE_READY:
                    $counts['ready']++;
                    break;
                case self::STATE_BLOCKED:
                    $counts['blocked']++;
                    break;
                case self::STATE_POSTED:
                    $counts['posted']++;
                    break;
                default:
                    $counts['skipped']++;
            }
        }

        return $counts;
    }

    /**
     * Which source tables the current database actually has.
     *
     * The student and store tables come from the legacy schema; when they are
     * absent the sweep has nothing to read and says so instead of pretending
     * there is no unposted money.
     *
     * @return array<string, array{table: string, available: bool}>
     */
    public function availableSources(): array
    {
        return [
            self::TYPE_FEES => ['table' => 'fee_payments', 'available' => Schema::hasTable('fee_payments')],
            self::TYPE_PACKAGES => ['table' => 'package_orders', 'available' => Schema::hasTable('package_orders')],
            self::TYPE_PRODUCTS => ['table' => 'product_orders', 'available' => Schema::hasTable('product_orders')],
        ];
    }

    /**
     * @return int[]
     */
    protected function candidateIds(string $type, ?string $upToDate, int $limit): array
    {
        if ($type === self::TYPE_FEES && Schema::hasTable('fee_payments')) {
            $query = DB::table('fee_payments as fp')
                ->whereNull('fp.deleted_at')
                ->whereRaw('(fp.is_paid = 1 OR UPPER(fp.payment_status) IN (?, ?))', ['PAID', 'SUCCESS'])
                ->where('fp.is_cancelled', 0)
                ->where('fp.is_refunded', 0)
                ->where('fp.amount', '>', 0)
                ->where(fn ($q) => $q->whereNull('fp.payment_method')->orWhereNotIn('fp.payment_method', [self::IMPORTED_METHOD, self::VOUCHER_METHOD]))
                ->orderBy('fp.payment_date')
                ->orderBy('fp.id');

            if ($upToDate) {
                $query->where('fp.payment_date', '<=', $upToDate);
            }

            return $query->limit($limit)->pluck('fp.id')->all();
        }

        if ($type === self::TYPE_PACKAGES && Schema::hasTable('package_orders')) {
            $query = DB::table('package_orders as po')
                ->whereNull('po.deleted_at')
                ->where('po.paid', 1)
                ->orderBy('po.date')
                ->orderBy('po.id');

            if ($upToDate) {
                $query->where(function ($q) use ($upToDate) {
                    $q->whereNull('po.date')->orWhere('po.date', '<=', $upToDate);
                });
            }

            return $query->limit($limit)->pluck('po.id')->all();
        }

        if ($type === self::TYPE_PRODUCTS && Schema::hasTable('product_orders')) {
            $query = DB::table('product_orders as po')
                ->whereNull('po.deleted_at')
                ->where('po.paid', 1)
                ->orderBy('po.id');

            if ($upToDate) {
                $query->where(function ($q) use ($upToDate) {
                    $q->whereNull('po.created_at')->orWhere('po.created_at', '<=', $upToDate . ' 23:59:59');
                });
            }

            return $query->limit($limit)->pluck('po.id')->all();
        }

        return [];
    }

    //--------------------------------------------------
    // Internals
    //--------------------------------------------------

    /**
     * Attach the resolved rule, or turn a refusal into a blocked state that
     * carries the accountant-facing message.
     */
    protected function attachRule(array $evaluation, int $entityId): array
    {
        try {
            $evaluation['rule'] = $this->postingRules->requireRule($entityId, (string) $evaluation['rule_key']);
        } catch (PostingRuleException $e) {
            $evaluation['state'] = self::STATE_BLOCKED;
            $evaluation['message'] = $e->getMessage();
        }

        return $evaluation;
    }

    protected function createEntry(PostingRule $rule, array $data, ?int $userId = null): JournalEntry
    {
        $amount = round((float) $data['amount'], 3);
        $narration = $data['narration'];
        $this->lastEntryWasDuplicate = false;
        $partner = $data['partner'] ?? null;

        // The books know the students by their codes
        if (($partner['type'] ?? null) === LedgerParty::PARTNER_TYPES[LedgerParty::STUDENT]) {
            $partner['name'] = $this->vouchers->student((int) $partner['id'])?->party_name ?? $partner['name'];
        }

        $commission = $rule->calculateCommission($amount);
        $netDebit = round($amount - $commission, 4);

        if ($commission > 0 && $rule->commission_account_id) {
            $lines = [
                [
                    'account_id' => $rule->debit_account_id,
                    'description' => $narration,
                    'debit' => $netDebit,
                    'credit' => 0,
                    'line_order' => 0,
                ],
                [
                    'account_id' => $rule->commission_account_id,
                    'description' => __('عمولة تحصيل بوابة الدفع') . ' — ' . $data['reference'],
                    'debit' => $commission,
                    'credit' => 0,
                    'line_order' => 1,
                ],
                [
                    'account_id' => $rule->credit_account_id,
                    'partner_id' => $partner['id'] ?? null,
                    'partner_type' => $partner['type'] ?? null,
                    'partner_name' => $partner['name'] ?? null,
                    'description' => $narration,
                    'debit' => 0,
                    'credit' => $amount,
                    'line_order' => 2,
                ],
            ];
        } else {
            $lines = [
                [
                    'account_id' => $rule->debit_account_id,
                    'partner_id' => $partner['id'] ?? null,
                    'partner_type' => $partner['type'] ?? null,
                    'partner_name' => $partner['name'] ?? null,
                    'description' => $narration,
                    'debit' => $amount,
                    'credit' => 0,
                    'line_order' => 0,
                ],
                [
                    'account_id' => $rule->credit_account_id,
                    'description' => $narration,
                    'debit' => 0,
                    'credit' => $amount,
                    'line_order' => 1,
                ],
            ];
        }

        try {
            return $this->journalEntries->create([
                'entity_id' => (int) $rule->entity_id,
                'journal_id' => (int) $rule->journal_id,
                'entry_date' => $data['entry_date'],
                'accounting_date' => $data['entry_date'],
                'reference' => $data['reference'],
                'source_reference' => $data['reference'],
                'entry_type' => $data['entry_type'],
                'narration' => $narration,
                'post_immediately' => (bool) $rule->auto_post,
            ], $lines, $userId);
        } catch (QueryException $e) {
            // Two runs reached the same movement: the unique index on
            // (entity_id, source_reference) rejected the duplicate. Return the
            // entry that already exists instead of failing the whole run.
            $existing = $this->existingEntry((int) $rule->entity_id, (string) $data['reference']);

            if ($existing) {
                $this->lastEntryWasDuplicate = true;

                return $existing;
            }

            throw $e;
        }
    }

    protected function result(string $type, int $id, ?string $reference, string $state, float $amount, ?string $ruleKey, $studentId, ?string $message, array $extra = []): array
    {
        return array_merge([
            'type' => $type,
            'id' => $id,
            'reference' => $reference,
            'state' => $state,
            'amount' => $amount,
            'rule_key' => $ruleKey,
            'student_id' => $studentId !== null ? (int) $studentId : null,
            'message' => $message,
            'entry' => null,
            'cogs_entry' => null,
            'warnings' => [],
        ], $extra);
    }

    protected function alreadyPosted(string $type, int $id, string $reference, JournalEntry $entry, ?float $currentAmount = null): array
    {
        if ($entry->isDraft()) {
            return $this->result($type, $id, $reference, self::STATE_SKIPPED, (float) $entry->total_debit, null, null,
                __('يوجد قيد مسودة لهذه الحركة (:number). رحّله أو احذفه ثم أعد التشغيل.', ['number' => $entry->entry_number]), [
                    'entry' => $entry,
                ]);
        }

        $message = __('مُرحّلة بالفعل بالقيد :number.', ['number' => $entry->entry_number]);

        // The movement may be edited in the other system after it was posted.
        // The entry is never touched (it is already in the books); the
        // difference is reported so the accountant can decide on an adjustment.
        if ($currentAmount !== null && abs($currentAmount - (float) $entry->total_debit) > 0.0001) {
            $message = __('مُرحّلة بالقيد :number، لكن مبلغ الحركة تغيّر بعد الترحيل (القيد :posted والحركة الآن :current) ويحتاج تسوية.', [
                'number' => $entry->entry_number,
                'posted' => number_format((float) $entry->total_debit, 3),
                'current' => number_format($currentAmount, 3),
            ]);
        }

        return $this->result($type, $id, $reference, self::STATE_POSTED, (float) $entry->total_debit, null, null, $message, [
            'entry' => $entry,
        ]);
    }

    /**
     * The entry already generated for this movement, if any.
     *
     * source_reference is the idempotency key and carries a unique index, so a
     * second run (or two overlapping runs) cannot produce a second entry.
     * The reference fallback covers entries created before the column existed.
     */
    protected function existingEntry(int $entityId, string $reference): ?JournalEntry
    {
        return JournalEntry::where('entity_id', $entityId)
            ->where(function ($query) use ($reference) {
                $query->where('source_reference', $reference)
                    ->orWhere(function ($legacy) use ($reference) {
                        $legacy->whereNull('source_reference')->where('reference', $reference);
                    });
            })
            ->first();
    }

    protected function feePaymentRow(int $feePaymentId): ?object
    {
        if (!Schema::hasTable('fee_payments')) {
            return null;
        }

        $query = DB::table('fee_payments as fp')
            ->where('fp.id', $feePaymentId)
            ->whereNull('fp.deleted_at')
            ->select([
                'fp.id',
                'fp.amount',
                'fp.payment_date',
                'fp.payment_status',
                'fp.is_paid',
                'fp.is_cancelled',
                'fp.is_refunded',
                'fp.payment_method',
                'fp.user_id as payer_user_id',
            ]);

        if (Schema::hasTable('student_semester_fees')) {
            $query->leftJoin('student_semester_fees as ssf', function ($join) {
                $join->on('ssf.id', '=', 'fp.student_semester_fee_id')->whereNull('ssf.deleted_at');
            })->addSelect('ssf.student_id', 'ssf.months_count');
        }

        if (Schema::hasTable('semester_fees')) {
            $query->leftJoin('semester_fees as sf', function ($join) {
                $join->on('sf.id', '=', 'ssf.semester_fee_id')->whereNull('sf.deleted_at');
            })->addSelect('sf.fee as semester_fee');
        }

        return $query->first();
    }

    /**
     * Full payment when the amount covers the whole expected fee, otherwise an
     * installment. The caller may force either rule explicitly.
     */
    protected function feePaymentKind(object $row, ?string $forcedRuleKey): string
    {
        if ($forcedRuleKey === PostingRuleService::RULE_STUDENT_FEE_FULL) {
            return self::FEE_KIND_FULL;
        }

        if ($forcedRuleKey === PostingRuleService::RULE_STUDENT_FEE_INSTALLMENT) {
            return self::FEE_KIND_INSTALLMENT;
        }

        $expected = (float) ($row->semester_fee ?? 0) * max(1, (int) ($row->months_count ?? 1));
        $amount = (float) $row->amount;

        return $expected > 0 && $amount + 0.0001 >= $expected
            ? self::FEE_KIND_FULL
            : self::FEE_KIND_INSTALLMENT;
    }

    protected function packageOrderRow(int $orderId): ?object
    {
        if (!Schema::hasTable('package_orders')) {
            return null;
        }

        $query = DB::table('package_orders as po')
            ->where('po.id', $orderId)
            ->whereNull('po.deleted_at')
            ->select([
                'po.id',
                'po.package_id',
                'po.student_id',
                'po.user_id as payer_user_id',
                'po.date',
                'po.price',
                'po.discount',
                'po.total_price',
                'po.paid',
                'po.created_at',
            ]);

        if (Schema::hasTable('packages') && Schema::hasColumn('packages', 'total_price')) {
            $query->leftJoin('packages as p', function ($join) {
                $join->on('p.id', '=', 'po.package_id')->whereNull('p.deleted_at');
            })->addSelect('p.total_price as package_total');
        }

        return $query->first();
    }

    protected function productOrderRow(int $orderId): ?object
    {
        if (!Schema::hasTable('product_orders')) {
            return null;
        }

        return DB::table('product_orders')
            ->where('id', $orderId)
            ->whereNull('deleted_at')
            ->select(['id', 'user_id', 'total_price', 'paid', 'post_date', 'transaction_date', 'created_at'])
            ->first();
    }

    /**
     * @return array<int, object>
     */
    protected function productOrderItems(int $orderId): array
    {
        if (!Schema::hasTable('product_order_items')) {
            return [];
        }

        $query = DB::table('product_order_items as poi')
            ->where('poi.product_order_id', $orderId)
            ->select(['poi.product_id', 'poi.quantity', 'poi.price', 'poi.total_price']);

        if (Schema::hasTable('products')) {
            $hasStock = Schema::hasColumn('products', 'quantity_in_store');
            $hasCost = Schema::hasColumn('products', 'cost_price');

            $query->leftJoin('products as p', function ($join) {
                $join->on('p.id', '=', 'poi.product_id')->whereNull('p.deleted_at');
            })
                ->addSelect(DB::raw($hasStock ? 'p.quantity_in_store as quantity_in_store' : 'NULL as quantity_in_store'))
                ->addSelect(DB::raw($hasCost ? 'p.cost_price as cost_price' : 'NULL as cost_price'));
        }

        return $query->get()->all();
    }

    protected function productLabel(object $item): string
    {
        $productId = (int) ($item->product_id ?? 0);

        if ($productId && Schema::hasTable('product_translations') && Schema::hasColumn('product_translations', 'name')) {
            $name = DB::table('product_translations')
                ->where('product_id', $productId)
                ->where('locale', 'ar')
                ->value('name');

            if ($name) {
                return (string) $name;
            }
        }

        return '#' . $productId;
    }

    protected function productOrderDate(object $row): string
    {
        return $this->normalizeDate($row->post_date ?? $row->transaction_date ?? $row->created_at ?? null);
    }

    protected function studentName(?int $studentId): ?string
    {
        if (!$studentId || !Schema::hasTable('students')) {
            return null;
        }

        if (Schema::hasTable('student_translations')) {
            $name = DB::table('student_translations')
                ->where('student_id', $studentId)
                ->where('locale', 'ar')
                ->value('student_name');

            if ($name) {
                return (string) $name;
            }

            $name = DB::table('student_translations')->where('student_id', $studentId)->value('student_name');
            if ($name) {
                return (string) $name;
            }
        }

        return null;
    }

    protected function userName($userId): ?string
    {
        if (!$userId || !Schema::hasTable('users')) {
            return null;
        }

        $name = DB::table('users')->where('id', $userId)->value('name');

        return $name ? (string) $name : null;
    }

    protected function isPaidRow(object $row): bool
    {
        if ((int) ($row->is_paid ?? 0) === 1) {
            return true;
        }

        return in_array(strtoupper((string) ($row->payment_status ?? '')), ['PAID', 'SUCCESS'], true);
    }

    protected function normalizeDate($value): string
    {
        if (empty($value)) {
            return now()->toDateString();
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable $e) {
            return now()->toDateString();
        }
    }
}
