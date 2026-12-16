<?php

namespace Tests\Feature\Accounting;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Exceptions\PostingRuleException;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Accounting\Services\StudentBillingPostingService;
use Spatie\Permission\Middleware\PermissionMiddleware;

/**
 * Routing wiring for the student / parent collection types.
 *
 * The legacy tables (students, fee_payments, package_orders, product_orders...)
 * are not part of the application migrations, so they are created here the way
 * they exist in the production dump, then emptied for every test.
 */
class PostingRuleWiringTest extends AccountingTestCase
{
    protected StudentBillingPostingService $billing;
    protected PostingRuleService $rules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PermissionMiddleware::class);
        $this->user->forceFill(['email_verified_at' => now()])->save();

        $this->accounts['activities_revenue'] = $this->makeAccount('41020101', AccountType::INCOME, 'إيرادات الأنشطة');
        $this->accounts['store_revenue'] = $this->makeAccount('41020201', AccountType::INCOME, 'إيرادات مبيعات المنتجات');
        $this->accounts['packages_revenue'] = $this->makeAccount('410301', AccountType::INCOME, 'إيرادات أخرى');
        $this->accounts['installments_revenue'] = $this->makeAccount('41010102', AccountType::INCOME, 'إيرادات أقساط');
        $this->accounts['cogs'] = $this->makeAccount('52020101', AccountType::EXPENSE, 'تكلفة المبيعات');

        $this->createLegacyTables();
        $this->clearLegacyTables();

        $this->billing = app(StudentBillingPostingService::class);
        $this->rules = app(PostingRuleService::class);
    }

    protected function createLegacyTables(): void
    {
        if (!Schema::hasTable('students')) {
            Schema::create('students', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->tinyInteger('status')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('student_translations')) {
            Schema::create('student_translations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('student_id');
                $table->string('locale');
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('semester_fees')) {
            Schema::create('semester_fees', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semester_id')->nullable();
                $table->double('fee')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('student_semester_fees')) {
            Schema::create('student_semester_fees', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semester_fee_id')->nullable();
                $table->unsignedBigInteger('student_id')->nullable();
                $table->integer('months_count')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('fee_payments')) {
            Schema::create('fee_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('student_semester_fee_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->decimal('amount', 10, 2)->default(0);
                $table->date('payment_date')->nullable();
                $table->string('payment_status')->nullable();
                $table->boolean('is_paid')->default(false);
                $table->boolean('is_cancelled')->default(false);
                $table->boolean('is_refunded')->default(false);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('package_orders')) {
            Schema::create('package_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('package_id')->nullable();
                $table->unsignedBigInteger('student_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('date')->nullable();
                $table->decimal('price', 12, 3)->default(0);
                $table->decimal('discount', 12, 3)->default(0);
                $table->decimal('total_price', 12, 3)->default(0);
                $table->boolean('paid')->default(false);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('category_id')->default(1);
                $table->decimal('price', 10, 2)->default(0);
                $table->decimal('cost_price', 10, 2)->nullable();
                $table->integer('quantity_in_store')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('product_orders')) {
            Schema::create('product_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->decimal('total_price', 12, 3)->default(0);
                $table->string('post_date')->nullable();
                $table->string('transaction_date')->nullable();
                $table->boolean('paid')->default(false);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('product_order_items')) {
            Schema::create('product_order_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_order_id');
                $table->unsignedBigInteger('product_id');
                $table->integer('quantity')->default(1);
                $table->decimal('price', 12, 3)->default(0);
                $table->decimal('total_price', 12, 3)->default(0);
                $table->timestamps();
            });
        }
    }

    protected function clearLegacyTables(): void
    {
        foreach ([
            'fee_payments',
            'student_semester_fees',
            'semester_fees',
            'package_orders',
            'product_order_items',
            'product_orders',
            'products',
            'student_translations',
            'students',
        ] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
    }

    //--------------------------------------------------
    // Fixtures
    //--------------------------------------------------

    protected function configureRule(string $ruleKey, $debit, $credit, bool $active = true, bool $autoPost = true): PostingRule
    {
        $this->rules->ensureDefaultRulesForEntity($this->entity->id);

        $rule = PostingRule::where('entity_id', $this->entity->id)->where('rule_key', $ruleKey)->firstOrFail();
        $rule->update([
            'debit_account_id' => $debit?->id,
            'credit_account_id' => $credit?->id,
            'journal_id' => $this->journal->id,
            'is_active' => $active,
            'auto_post' => $autoPost,
        ]);

        return $rule->fresh();
    }

    protected function makeStudent(string $name, ?int $parentId = null): int
    {
        $id = (int) DB::table('students')->insertGetId([
            'parent_id' => $parentId,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('student_translations')->insert([
            'student_id' => $id,
            'locale' => 'ar',
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    protected function makeFeePayment(int $studentId, float $amount, float $semesterFee = 0, int $months = 1, string $date = '2026-03-01', array $overrides = []): int
    {
        $semesterFeeId = (int) DB::table('semester_fees')->insertGetId([
            'semester_id' => 1,
            'fee' => $semesterFee,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $studentSemesterFeeId = (int) DB::table('student_semester_fees')->insertGetId([
            'semester_fee_id' => $semesterFeeId,
            'student_id' => $studentId,
            'months_count' => $months,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('fee_payments')->insertGetId(array_merge([
            'student_semester_fee_id' => $studentSemesterFeeId,
            'user_id' => $this->user->id,
            'amount' => $amount,
            'payment_date' => $date,
            'payment_status' => 'PAID',
            'is_paid' => 1,
            'is_cancelled' => 0,
            'is_refunded' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makePackageOrder(int $studentId, float $total, array $overrides = []): int
    {
        return (int) DB::table('package_orders')->insertGetId(array_merge([
            'package_id' => null,
            'student_id' => $studentId,
            'user_id' => $this->user->id,
            'date' => '2026-03-05',
            'price' => $total,
            'discount' => 0,
            'total_price' => $total,
            'paid' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeProduct(string $name, float $price, int $quantity, ?float $cost = null): int
    {
        return (int) DB::table('products')->insertGetId([
            'category_id' => 1,
            'price' => $price,
            'cost_price' => $cost,
            'quantity_in_store' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param array<int, array{0: int, 1: int, 2: float}> $items product id, quantity, unit price
     */
    protected function makeProductOrder(array $items, ?float $total = null, bool $paid = true): int
    {
        $orderId = (int) DB::table('product_orders')->insertGetId([
            'user_id' => $this->user->id,
            'total_price' => $total ?? array_sum(array_map(fn ($item) => $item[1] * $item[2], $items)),
            'post_date' => '2026-03-07',
            'paid' => $paid ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($items as [$productId, $quantity, $price]) {
            DB::table('product_order_items')->insert([
                'product_order_id' => $orderId,
                'product_id' => $productId,
                'quantity' => $quantity,
                'price' => $price,
                'total_price' => $quantity * $price,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $orderId;
    }

    protected function debitLine(JournalEntry $entry)
    {
        return $entry->lines->sortByDesc('debit')->first();
    }

    protected function creditLine(JournalEntry $entry)
    {
        return $entry->lines->sortByDesc('credit')->first();
    }

    //--------------------------------------------------
    // Rules
    //--------------------------------------------------

    public function test_the_new_rules_are_created_with_empty_accounts(): void
    {
        $this->rules->ensureDefaultRulesForEntity($this->entity->id);

        $expected = [
            PostingRuleService::RULE_STUDENT_FEE_FULL => PostingRuleService::MODULE_STUDENTS,
            PostingRuleService::RULE_STUDENT_FEE_INSTALLMENT => PostingRuleService::MODULE_STUDENTS,
            PostingRuleService::RULE_ACTIVITY_SUBSCRIPTION => PostingRuleService::MODULE_STUDENTS,
            PostingRuleService::RULE_PACKAGE_SUBSCRIPTION => PostingRuleService::MODULE_STUDENTS,
            PostingRuleService::RULE_PRODUCT_ORDER_SALE => PostingRuleService::MODULE_STORE,
            PostingRuleService::RULE_PRODUCT_ORDER_COGS => PostingRuleService::MODULE_STORE,
        ];

        foreach ($expected as $ruleKey => $module) {
            $rule = PostingRule::where('entity_id', $this->entity->id)->where('rule_key', $ruleKey)->first();

            $this->assertNotNull($rule, "Rule {$ruleKey} was not created.");
            $this->assertSame($module, $rule->module);
            $this->assertNull($rule->debit_account_id, "Rule {$ruleKey} must start with an empty debit account.");
            $this->assertNull($rule->credit_account_id, "Rule {$ruleKey} must start with an empty credit account.");
            $this->assertNull($rule->journal_id, "Rule {$ruleKey} must start with no journal.");
            $this->assertTrue($rule->is_active);
        }
    }

    public function test_settings_screen_shows_all_routing_modules(): void
    {
        $response = $this->get(route('accounting.posting-rules.index'));

        $response->assertOk();
        $response->assertSee('سداد رسوم دراسية كاملة');
        $response->assertSee('سداد قسط من الرسوم الدراسية');
        $response->assertSee('اشتراك نشاط');
        $response->assertSee('اشتراك باقة');
        $response->assertSee('طلب شراء منتج - إيراد');
        $response->assertSee('طلب شراء منتج - تكلفة المبيعات');
        $response->assertSee('الطلاب والتحصيل');
        $response->assertSee('المتجر');
        $response->assertSee('يحتاج ضبط');
    }

    public function test_saving_the_screen_updates_the_new_rules(): void
    {
        $this->rules->ensureDefaultRulesForEntity($this->entity->id);
        $rule = PostingRule::where('entity_id', $this->entity->id)
            ->where('rule_key', PostingRuleService::RULE_PACKAGE_SUBSCRIPTION)
            ->firstOrFail();

        $response = $this->put(route('accounting.posting-rules.update', $this->entity->id), [
            'rules' => [
                $rule->id => [
                    'debit_account_id' => $this->accounts['ar']->id,
                    'credit_account_id' => $this->accounts['packages_revenue']->id,
                    'journal_id' => $this->journal->id,
                    'auto_post' => 1,
                    'is_active' => 1,
                ],
            ],
        ]);

        $response->assertRedirect();
        $rule->refresh();

        $this->assertSame($this->accounts['ar']->id, $rule->debit_account_id);
        $this->assertSame($this->accounts['packages_revenue']->id, $rule->credit_account_id);
    }

    //--------------------------------------------------
    // Refusals
    //--------------------------------------------------

    public function test_fee_payment_is_refused_when_the_rule_has_no_accounts(): void
    {
        $studentId = $this->makeStudent('أحمد سالم');
        $paymentId = $this->makeFeePayment($studentId, 500, 500);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, null, null);

        try {
            $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);
            $this->fail('A fee payment must be refused while its rule has no accounts.');
        } catch (PostingRuleException $e) {
            $this->assertStringContainsString('سداد رسوم دراسية كاملة', $e->getMessage());
            $this->assertStringContainsString('الحساب المدين', $e->getMessage());
        }

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_fee_payment_is_refused_when_the_rule_is_stopped(): void
    {
        $studentId = $this->makeStudent('منى خالد');
        $paymentId = $this->makeFeePayment($studentId, 500, 500);

        $this->configureRule(
            PostingRuleService::RULE_STUDENT_FEE_FULL,
            $this->accounts['ar'],
            $this->accounts['revenue'],
            false
        );

        try {
            $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);
            $this->fail('A fee payment must be refused while its rule is stopped.');
        } catch (PostingRuleException $e) {
            $this->assertStringContainsString('موقوفة', $e->getMessage());
        }

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_activity_subscription_is_refused_without_a_rule(): void
    {
        $studentId = $this->makeStudent('يوسف');

        $this->expectException(PostingRuleException::class);
        $this->billing->postActivitySubscription($this->entity->id, [
            'student_id' => $studentId,
            'amount' => 150,
            'date' => '2026-03-10',
        ], $this->user->id);
    }

    //--------------------------------------------------
    // Posting
    //--------------------------------------------------

    public function test_full_fee_payment_posts_with_the_rule_accounts(): void
    {
        $studentId = $this->makeStudent('سارة محمد');
        $paymentId = $this->makeFeePayment($studentId, 1200, 1200);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);

        $result = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $result['state']);

        $entry = $result['entry']->fresh();
        $this->assertTrue($entry->isPosted());
        $this->assertSame('FEEPAY-' . $paymentId, $entry->reference);
        $this->assertEqualsWithDelta(1200.0, (float) $entry->total_debit, 0.001);

        $debit = $this->debitLine($entry);
        $this->assertSame($this->accounts['ar']->id, $debit->account_id);
        $this->assertSame($studentId, $debit->partner_id);
        $this->assertSame('student', $debit->partner_type);
        $this->assertSame('سارة محمد', $debit->partner_name);

        $this->assertSame($this->accounts['revenue']->id, $this->creditLine($entry)->account_id);
    }

    public function test_partial_fee_payment_uses_the_installment_rule(): void
    {
        $studentId = $this->makeStudent('عمر');
        $paymentId = $this->makeFeePayment($studentId, 300, 1200);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);
        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_INSTALLMENT, $this->accounts['ar'], $this->accounts['installments_revenue']);

        $result = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $result['state']);
        $this->assertSame(PostingRuleService::RULE_STUDENT_FEE_INSTALLMENT, $result['rule_key']);
        $this->assertSame($this->accounts['installments_revenue']->id, $this->creditLine($result['entry']->fresh())->account_id);
    }

    public function test_package_order_posts_against_the_package_rule(): void
    {
        $studentId = $this->makeStudent('ليلى');
        $orderId = $this->makePackageOrder($studentId, 450);

        $this->configureRule(PostingRuleService::RULE_PACKAGE_SUBSCRIPTION, $this->accounts['ar'], $this->accounts['packages_revenue']);

        $result = $this->billing->postPackageOrder($this->entity->id, $orderId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $result['state']);
        $entry = $result['entry']->fresh();
        $this->assertSame('PKGORD-' . $orderId, $entry->reference);
        $this->assertEqualsWithDelta(450.0, (float) $entry->total_debit, 0.001);
        $this->assertSame($studentId, $this->debitLine($entry)->partner_id);
        $this->assertSame($this->accounts['packages_revenue']->id, $this->creditLine($entry)->account_id);
    }

    public function test_activity_subscription_posts_when_the_rule_is_ready(): void
    {
        $studentId = $this->makeStudent('خالد');

        $this->configureRule(PostingRuleService::RULE_ACTIVITY_SUBSCRIPTION, $this->accounts['ar'], $this->accounts['activities_revenue']);

        $result = $this->billing->postActivitySubscription($this->entity->id, [
            'student_id' => $studentId,
            'amount' => 175.5,
            'date' => '2026-03-12',
            'activity_id' => 7,
        ], $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $result['state']);
        $entry = $result['entry']->fresh();
        $this->assertSame('ACTSUB-' . $studentId . '-7-2026-03-12', $entry->reference);
        $this->assertEqualsWithDelta(175.5, (float) $entry->total_debit, 0.001);
        $this->assertSame($studentId, $this->debitLine($entry)->partner_id);
        $this->assertSame($this->accounts['activities_revenue']->id, $this->creditLine($entry)->account_id);

        // A second call for the same subscription must not double post.
        $again = $this->billing->postActivitySubscription($this->entity->id, [
            'student_id' => $studentId,
            'amount' => 175.5,
            'date' => '2026-03-12',
            'activity_id' => 7,
        ], $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $again['state']);
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_product_order_posts_revenue_and_cost_and_leaves_the_store_tables_untouched(): void
    {
        $uniform = $this->makeProduct('زي رسمي', 50, 10, 30);
        $bag = $this->makeProduct('حقيبة', 80, 5, 45);

        $orderId = $this->makeProductOrder([[$uniform, 2, 50], [$bag, 1, 80]]);

        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_SALE, $this->accounts['ar'], $this->accounts['store_revenue']);
        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_COGS, $this->accounts['cogs'], $this->accounts['inventory']);

        $result = $this->billing->postProductOrder($this->entity->id, $orderId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $result['state']);
        $this->assertEmpty($result['warnings']);

        $sale = $result['entry']->fresh();
        $this->assertEqualsWithDelta(180.0, (float) $sale->total_debit, 0.001);
        $this->assertSame($this->accounts['store_revenue']->id, $this->creditLine($sale)->account_id);
        $this->assertSame('customer', $this->debitLine($sale)->partner_type);

        // Read-only on the other system's tables: quantities are not touched.
        $this->assertSame(10, (int) DB::table('products')->where('id', $uniform)->value('quantity_in_store'));
        $this->assertSame(5, (int) DB::table('products')->where('id', $bag)->value('quantity_in_store'));

        $cogs = $result['cogs_entry']->fresh();
        $this->assertNotNull($cogs);
        $this->assertSame('PRDORD-' . $orderId . '-COGS', $cogs->reference);
        $this->assertEqualsWithDelta(105.0, (float) $cogs->total_debit, 0.001);
        $this->assertSame($this->accounts['cogs']->id, $this->debitLine($cogs)->account_id);
        $this->assertSame($this->accounts['inventory']->id, $this->creditLine($cogs)->account_id);
    }

    public function test_product_order_without_cost_price_posts_the_sale_and_warns(): void
    {
        $product = $this->makeProduct('تيشيرت', 40, 6, null);
        $orderId = $this->makeProductOrder([[$product, 2, 40]]);

        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_SALE, $this->accounts['ar'], $this->accounts['store_revenue']);
        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_COGS, $this->accounts['cogs'], $this->accounts['inventory']);

        $result = $this->billing->postProductOrder($this->entity->id, $orderId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $result['state']);
        $this->assertNull($result['cogs_entry']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertStringContainsString('سعر تكلفة', implode(' ', $result['warnings']));

        $this->assertSame(6, (int) DB::table('products')->where('id', $product)->value('quantity_in_store'));
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_product_order_posts_even_when_store_quantity_is_low(): void
    {
        $product = $this->makeProduct('كاب', 25, 1, 10);
        $orderId = $this->makeProductOrder([[$product, 3, 25]]);

        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_SALE, $this->accounts['ar'], $this->accounts['store_revenue']);
        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_COGS, $this->accounts['cogs'], $this->accounts['inventory']);

        $result = $this->billing->postProductOrder($this->entity->id, $orderId, $this->user->id);

        // The stock count belongs to the other system, so a low quantity never
        // blocks the accounting entry and is never corrected from here.
        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $result['state']);
        $this->assertSame(1, (int) DB::table('products')->where('id', $product)->value('quantity_in_store'));
        $this->assertSame(2, JournalEntry::count());
    }

    public function test_unpaid_movements_are_skipped(): void
    {
        $studentId = $this->makeStudent('هدى');
        $paymentId = $this->makeFeePayment($studentId, 500, 500, 1, '2026-03-01', ['is_paid' => 0, 'payment_status' => 'UNPAID']);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);

        $result = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_SKIPPED, $result['state']);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_posting_the_same_payment_twice_does_not_duplicate_the_entry(): void
    {
        $studentId = $this->makeStudent('نور');
        $paymentId = $this->makeFeePayment($studentId, 600, 600);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);

        $first = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);
        $second = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $second['state']);
        $this->assertSame($first['entry']->id, $second['entry']->id);
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_a_rule_without_auto_post_leaves_a_draft_entry(): void
    {
        $studentId = $this->makeStudent('ماجد');
        $paymentId = $this->makeFeePayment($studentId, 700, 700);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue'], true, false);

        $result = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);
        $entry = $result['entry']->fresh();

        $this->assertTrue($entry->isDraft());

        // The next run must not create a second draft for the same movement.
        $again = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);
        $this->assertSame(StudentBillingPostingService::STATE_SKIPPED, $again['state']);
        $this->assertSame(1, JournalEntry::count());
    }

    //--------------------------------------------------
    // A parent with more than one child
    //--------------------------------------------------

    public function test_a_parent_payment_is_never_spread_over_a_sibling(): void
    {
        $parentId = $this->user->id;
        $first = $this->makeStudent('الابن الأول', $parentId);
        $second = $this->makeStudent('الابن الثاني', $parentId);

        $firstPayment = $this->makeFeePayment($first, 800, 800);
        $secondPayment = $this->makeFeePayment($second, 950, 950);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);

        $firstResult = $this->billing->postFeePayment($this->entity->id, $firstPayment, $this->user->id);
        $secondResult = $this->billing->postFeePayment($this->entity->id, $secondPayment, $this->user->id);

        $this->assertSame(2, JournalEntry::count());

        $firstEntry = $firstResult['entry']->fresh();
        $secondEntry = $secondResult['entry']->fresh();

        $this->assertEqualsWithDelta(800.0, (float) $firstEntry->total_debit, 0.001);
        $this->assertEqualsWithDelta(950.0, (float) $secondEntry->total_debit, 0.001);

        $this->assertSame($first, $this->debitLine($firstEntry)->partner_id);
        $this->assertSame($second, $this->debitLine($secondEntry)->partner_id);

        $this->assertFalse(JournalEntry::where('total_debit', 1750)->exists());
    }

    //--------------------------------------------------
    // Idempotency and read-only guarantees
    //--------------------------------------------------

    public function test_the_source_reference_is_unique_in_the_database(): void
    {
        $studentId = $this->makeStudent('بدر');
        $paymentId = $this->makeFeePayment($studentId, 500, 500);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);

        $result = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);
        $entry = $result['entry']->fresh();

        $this->assertSame('FEEPAY-' . $paymentId, $entry->source_reference);

        $this->expectException(\Illuminate\Database\QueryException::class);

        JournalEntry::create([
            'entity_id' => $this->entity->id,
            'journal_id' => $this->journal->id,
            'entry_number' => 'DUP-1',
            'entry_date' => '2026-03-01',
            'reference' => 'FEEPAY-' . $paymentId,
            'source_reference' => 'FEEPAY-' . $paymentId,
            'narration' => 'قيد مكرر',
        ]);
    }

    public function test_editing_the_movement_after_posting_does_not_create_a_second_entry(): void
    {
        $studentId = $this->makeStudent('جنى');
        $paymentId = $this->makeFeePayment($studentId, 500, 500);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);

        $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);

        // The other system changes the amount afterwards.
        DB::table('fee_payments')->where('id', $paymentId)->update(['amount' => 650]);

        $again = $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);

        $this->assertSame(StudentBillingPostingService::STATE_POSTED, $again['state']);
        $this->assertSame(1, JournalEntry::count());
        $this->assertStringContainsString('تغيّر بعد الترحيل', (string) $again['message']);
    }

    public function test_no_store_or_student_table_is_ever_written(): void
    {
        $studentId = $this->makeStudent('وليد');
        $paymentId = $this->makeFeePayment($studentId, 500, 500);
        $product = $this->makeProduct('دفتر', 15, 20, 6);
        $orderId = $this->makeProductOrder([[$product, 4, 15]]);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);
        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_SALE, $this->accounts['ar'], $this->accounts['store_revenue']);
        $this->configureRule(PostingRuleService::RULE_PRODUCT_ORDER_COGS, $this->accounts['cogs'], $this->accounts['inventory']);

        $before = [
            'fee_payments' => DB::table('fee_payments')->orderBy('id')->get()->toArray(),
            'products' => DB::table('products')->orderBy('id')->get()->toArray(),
            'product_orders' => DB::table('product_orders')->orderBy('id')->get()->toArray(),
            'product_order_items' => DB::table('product_order_items')->orderBy('id')->get()->toArray(),
            'students' => DB::table('students')->orderBy('id')->get()->toArray(),
        ];

        $this->billing->postFeePayment($this->entity->id, $paymentId, $this->user->id);
        $this->billing->postProductOrder($this->entity->id, $orderId, $this->user->id);

        foreach ($before as $table => $rows) {
            $after = DB::table($table)->orderBy('id')->get()->toArray();
            $this->assertEquals($rows, $after, "The {$table} table must stay untouched.");
        }

        $this->assertSame(3, JournalEntry::count());
    }

    //--------------------------------------------------
    // Console command
    //--------------------------------------------------

    public function test_command_dry_run_reviews_without_writing(): void
    {
        $studentId = $this->makeStudent('سلمى');
        $this->makeFeePayment($studentId, 400, 400);
        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, null, null);

        $this->artisan('accounting:post-student-billing', [
            '--entity' => $this->entity->id,
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_command_posts_pending_movements(): void
    {
        $studentId = $this->makeStudent('أنس');
        $paymentId = $this->makeFeePayment($studentId, 500, 500);
        $packageOrderId = $this->makePackageOrder($studentId, 250);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);
        $this->configureRule(PostingRuleService::RULE_PACKAGE_SUBSCRIPTION, $this->accounts['ar'], $this->accounts['packages_revenue']);

        $this->artisan('accounting:post-student-billing', [
            '--entity' => $this->entity->id,
        ])->assertExitCode(0);

        $this->assertTrue(JournalEntry::where('reference', 'FEEPAY-' . $paymentId)->exists());
        $this->assertTrue(JournalEntry::where('reference', 'PKGORD-' . $packageOrderId)->exists());
        $this->assertSame(2, JournalEntry::count());
    }

    public function test_manual_run_from_the_screen_posts_and_flashes_the_result(): void
    {
        $studentId = $this->makeStudent('هاني');
        $paymentId = $this->makeFeePayment($studentId, 500, 500);

        $this->configureRule(PostingRuleService::RULE_STUDENT_FEE_FULL, $this->accounts['ar'], $this->accounts['revenue']);

        $response = $this->post(route('accounting.posting-rules.run', $this->entity->id));

        $response->assertRedirect(route('accounting.posting-rules.index', ['entity_id' => $this->entity->id]));
        $response->assertSessionHas('routing_run');
        $this->assertSame(1, $response->getSession()->get('routing_run')['posted']);
        $this->assertTrue(JournalEntry::where('source_reference', 'FEEPAY-' . $paymentId)->exists());
    }

    public function test_the_screen_shows_the_counter_of_movements_needing_setup(): void
    {
        $studentId = $this->makeStudent('سامي');
        $this->makeFeePayment($studentId, 500, 500);

        \Illuminate\Support\Facades\Gate::before(fn () => true);

        $response = $this->get(route('accounting.posting-rules.index'));

        $response->assertOk();
        $response->assertSee('حركات محتاجة ضبط');
        $response->assertSee('تشغيل الترحيل الآن');
    }

    public function test_command_reports_the_refusal_message_of_a_missing_rule_without_failing(): void
    {
        $studentId = $this->makeStudent('فرح');
        $this->makeFeePayment($studentId, 300, 300);

        $this->artisan('accounting:post-student-billing', [
            '--entity' => $this->entity->id,
        ])
            ->expectsOutputToContain('سداد رسوم دراسية كاملة')
            ->assertExitCode(0);

        // The movement stays pending: nothing is posted without its rule.
        $this->assertSame(0, JournalEntry::count());
        $this->assertSame(1, $this->billing->pendingCounts($this->entity->id)['blocked']);
    }
}
