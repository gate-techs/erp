<?php

namespace Tests\Feature\Accounting;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Models\DeferredRevenueRule;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\DeferredRevenueRecognitionService;
use Modules\Accounting\Services\FixedAssetService;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemStock;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Services\PurchaseInvoiceService;

class NewModulesTest extends AccountingTestCase
{
    protected function makeSupplier(string $name = 'مورد الكتب'): Supplier
    {
        return Supplier::create([
            'entity_id' => $this->entity->id,
            'code' => 'SUP-' . substr(md5($name), 0, 5),
            'name' => $name,
            'is_active' => true,
            'created_by' => $this->user->id,
        ]);
    }

    protected function makeWarehouse(): Warehouse
    {
        $w = Warehouse::create([
            'entity_id' => $this->entity->id, 'code' => 'WH-01', 'type' => 'main',
            'status' => 'active', 'created_by' => $this->user->id,
        ]);
        $w->translateOrNew('ar')->name = 'المخزن الرئيسي';
        $w->translateOrNew('en')->name = 'Main Warehouse';
        $w->save();
        return $w;
    }

    protected function makeItem(): Item
    {
        $category = \Modules\Inventory\Models\ItemCategory::create([
            'code' => 'CAT-01', 'status' => 'active', 'created_by' => $this->user->id,
        ]);
        $category->translateOrNew('ar')->name = 'قرطاسية';
        $category->translateOrNew('en')->name = 'Stationery';
        $category->save();

        $item = Item::create([
            'category_id' => $category->id,
            'code' => 'ITM-001', 'cost_price' => 10, 'selling_price' => 15,
            'status' => 'active', 'created_by' => $this->user->id,
        ]);
        $item->translateOrNew('ar')->name = 'كتاب';
        $item->translateOrNew('en')->name = 'Book';
        $item->save();
        return $item;
    }

    protected function setupPostingRules(): array
    {
        app(PostingRuleService::class)->ensureDefaultRulesForEntity($this->entity->id);

        $map = [
            PostingRuleService::RULE_PURCHASE_CREDIT => [$this->accounts['inventory']->id, $this->accounts['ap']->id],
            PostingRuleService::RULE_PURCHASE_CASH => [$this->accounts['inventory']->id, $this->accounts['cash']->id],
            PostingRuleService::RULE_PURCHASE_DISCOUNT => [$this->accounts['ap']->id, $this->accounts['revenue']->id],
            PostingRuleService::RULE_SUPPLIER_PAYMENT => [$this->accounts['ap']->id, $this->accounts['cash']->id],
        ];

        foreach ($map as $key => [$debit, $credit]) {
            PostingRule::where('entity_id', $this->entity->id)->where('rule_key', $key)->update([
                'debit_account_id' => $debit, 'credit_account_id' => $credit,
                'journal_id' => $this->journal->id, 'auto_post' => true, 'is_active' => true,
            ]);
        }

        return $map;
    }

    protected function purchase(array $overrides = [], ?array $items = null): PurchaseInvoice
    {
        $supplier = $this->makeSupplier();
        $warehouse = $this->makeWarehouse();
        $item = $this->makeItem();

        $items = $items ?? [
            ['item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10, 'unit_price' => 25],
        ];

        return app(PurchaseInvoiceService::class)->createInvoice(array_merge([
            'entity_id' => $this->entity->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'invoice_date' => '2026-03-05',
            'payment_type' => 'credit',
        ], $overrides), $items, $this->user->id);
    }

    //------------------------- posting rules -------------------------

    public function test_default_posting_rules_are_created_once_and_never_overwrite_edits(): void
    {
        $service = app(PostingRuleService::class);
        $service->ensureDefaultRulesForEntity($this->entity->id);
        // Four purchase rules, plus the student/collection and store rules added
        // by the routing wiring batch (they start with empty accounts).
        $this->assertSame(11, PostingRule::where('entity_id', $this->entity->id)->count());
        $this->assertSame(4, PostingRule::where('entity_id', $this->entity->id)
            ->where('module', PostingRuleService::MODULE_PURCHASES)
            ->count());

        $rule = PostingRule::where('entity_id', $this->entity->id)->where('rule_key', PostingRuleService::RULE_PURCHASE_CREDIT)->firstOrFail();
        $rule->update(['debit_account_id' => $this->accounts['inventory']->id, 'credit_account_id' => $this->accounts['ap']->id]);

        $service->getRulesForEntity($this->entity->id);

        $rule->refresh();
        $this->assertSame($this->accounts['inventory']->id, $rule->debit_account_id);
        $this->assertSame($this->accounts['ap']->id, $rule->credit_account_id);
    }

    public function test_bulk_update_saves_the_routing_choices(): void
    {
        $this->setupPostingRules();
        $rule = PostingRule::where('entity_id', $this->entity->id)->where('rule_key', PostingRuleService::RULE_PURCHASE_CASH)->firstOrFail();

        app(PostingRuleService::class)->bulkUpdate($this->entity->id, [
            $rule->id => [
                'debit_account_id' => $this->accounts['expense']->id,
                'credit_account_id' => $this->accounts['bank']->id,
                'journal_id' => $this->journal->id,
                'auto_post' => true, 'is_active' => true,
            ],
        ], $this->user->id);

        $rule->refresh();
        $this->assertSame($this->accounts['expense']->id, $rule->debit_account_id);
        $this->assertSame($this->accounts['bank']->id, $rule->credit_account_id);
    }

    //------------------------- purchases -------------------------

    public function test_a_credit_purchase_invoice_posts_inventory_against_the_supplier(): void
    {
        $this->setupPostingRules();
        $invoice = $this->purchase();

        $this->assertEqualsWithDelta(250.0, (float) $invoice->total_amount, 0.0001);
        $this->assertSame('unpaid', $invoice->payment_status);
        $this->assertNotNull($invoice->journal_entry_id);

        $entry = JournalEntry::with('lines')->findOrFail($invoice->journal_entry_id);
        $this->assertTrue($entry->isPosted());
        $this->assertEqualsWithDelta(250.0, (float) $entry->total_debit, 0.0001);
        $this->assertEqualsWithDelta(250.0, (float) $entry->lines->where('account_id', $this->accounts['inventory']->id)->sum('debit'), 0.0001);
        $this->assertEqualsWithDelta(250.0, (float) $entry->lines->where('account_id', $this->accounts['ap']->id)->sum('credit'), 0.0001);
    }

    public function test_a_credit_purchase_with_discount_keeps_the_supplier_balance_net(): void
    {
        $this->setupPostingRules();
        $invoice = $this->purchase(['discount_amount' => 50]);

        $this->assertEqualsWithDelta(200.0, (float) $invoice->total_amount, 0.0001);

        $main = JournalEntry::with('lines')->findOrFail($invoice->journal_entry_id);
        $this->assertEqualsWithDelta(250.0, (float) $main->total_debit, 0.0001);

        $discount = JournalEntry::with('lines')->findOrFail($invoice->discount_journal_entry_id);
        $this->assertEqualsWithDelta(50.0, (float) $discount->total_debit, 0.0001);

        $supplierNet = (float) $main->lines->where('account_id', $this->accounts['ap']->id)->sum('credit')
            - (float) $discount->lines->where('account_id', $this->accounts['ap']->id)->sum('debit');
        $this->assertEqualsWithDelta(200.0, $supplierNet, 0.0001);
    }

    public function test_a_cash_purchase_posts_one_balanced_entry_and_marks_the_invoice_paid(): void
    {
        $this->setupPostingRules();
        $invoice = $this->purchase(['payment_type' => 'cash', 'discount_amount' => 25]);

        $this->assertSame('paid', $invoice->payment_status);
        $this->assertEqualsWithDelta(225.0, (float) $invoice->paid_amount, 0.0001);

        $entry = JournalEntry::with('lines')->findOrFail($invoice->journal_entry_id);
        $this->assertEqualsWithDelta((float) $entry->total_debit, (float) $entry->total_credit, 0.0001);
        $this->assertEqualsWithDelta(250.0, (float) $entry->total_debit, 0.0001);
        $this->assertEqualsWithDelta(225.0, (float) $entry->lines->where('account_id', $this->accounts['cash']->id)->sum('credit'), 0.0001);
        $this->assertEqualsWithDelta(25.0, (float) $entry->lines->where('account_id', $this->accounts['revenue']->id)->sum('credit'), 0.0001);
    }

    public function test_purchase_stock_is_increased_and_the_item_cost_is_updated(): void
    {
        $this->setupPostingRules();
        $this->purchase();
        $item = Item::first();

        $this->assertEqualsWithDelta(10.0, (float) ItemStock::where('item_id', $item->id)->firstOrFail()->quantity, 0.0001);
        $this->assertEqualsWithDelta(25.0, (float) $item->fresh()->cost_price, 0.0001);
    }

    public function test_supplier_payment_settles_the_invoice_and_posts_the_cash_out(): void
    {
        $this->setupPostingRules();
        $invoice = $this->purchase();

        $payment = app(PurchaseInvoiceService::class)->registerPayment($invoice->fresh(), [
            'amount' => 100, 'payment_date' => '2026-03-20',
            'payment_account_id' => $this->accounts['cash']->id,
        ], $this->user->id);

        $this->assertNotNull($payment->journal_entry_id);
        $this->assertSame('partial', $invoice->fresh()->payment_status);
        $this->assertEqualsWithDelta(100.0, (float) $invoice->fresh()->paid_amount, 0.0001);

        $entry = JournalEntry::with('lines')->findOrFail($payment->journal_entry_id);
        $this->assertEqualsWithDelta(100.0, (float) $entry->lines->where('account_id', $this->accounts['ap']->id)->sum('debit'), 0.0001);
        $this->assertEqualsWithDelta(100.0, (float) $entry->lines->where('account_id', $this->accounts['cash']->id)->sum('credit'), 0.0001);
    }

    public function test_overpaying_a_supplier_invoice_is_refused(): void
    {
        $this->setupPostingRules();
        $invoice = $this->purchase();

        $this->expectException(ValidationException::class);
        app(PurchaseInvoiceService::class)->registerPayment($invoice->fresh(), [
            'amount' => 300, 'payment_date' => '2026-03-20',
        ], $this->user->id);
    }

    public function test_an_empty_purchase_invoice_is_refused(): void
    {
        $this->setupPostingRules();
        $this->expectException(ValidationException::class);
        $this->purchase([], []);
    }

    public function test_a_purchase_invoice_without_an_active_posting_rule_does_not_silently_skip_accounting(): void
    {
        $this->setupPostingRules();
        PostingRule::where('entity_id', $this->entity->id)->update(['is_active' => false]);

        try {
            $invoice = $this->purchase();
        } catch (ValidationException $e) {
            $this->assertTrue(true);
            return;
        }

        $this->fail('Invoice saved with no journal entry (stock moved, books untouched): ' . $invoice->invoice_number);
    }

    //------------------------- fixed assets -------------------------

    protected function assetPayload(array $overrides = []): array
    {
        return array_merge([
            'entity_id' => $this->entity->id,
            'name' => 'جهاز حاسوب',
            'asset_account_id' => $this->accounts['fixed']->id,
            'accumulated_depreciation_account_id' => $this->accounts['capital']->id,
            'depreciation_expense_account_id' => $this->accounts['expense']->id,
            'journal_id' => $this->journal->id,
            'acquisition_type' => 'purchase',
            'payment_account_id' => $this->accounts['cash']->id,
            'purchase_date' => '2026-01-15',
            'depreciation_start_date' => '2026-01-15',
            'purchase_cost' => 1200,
            'salvage_value' => 0,
            'useful_life_months' => 12,
            'execution_mode' => RecognitionExecutionMode::AUTO_POST->value,
        ], $overrides);
    }

    public function test_creating_an_asset_posts_the_purchase_and_builds_a_full_schedule(): void
    {
        $asset = app(FixedAssetService::class)->createAsset($this->assetPayload(), $this->user->id);

        $this->assertNotNull($asset->acquisition_journal_entry_id);
        $this->assertCount(12, $asset->depreciations);
        $this->assertEqualsWithDelta(100.0, (float) $asset->depreciations->first()->amount, 0.0001);
        $this->assertEqualsWithDelta(1200.0, (float) $asset->depreciations->sum('amount'), 0.0001);

        $entry = JournalEntry::with('lines')->findOrFail($asset->acquisition_journal_entry_id);
        $this->assertTrue($entry->isPosted(), 'auto_post must post the acquisition entry');
        $this->assertEqualsWithDelta(1200.0, (float) $entry->lines->where('account_id', $this->accounts['fixed']->id)->sum('debit'), 0.0001);
        $this->assertEqualsWithDelta(1200.0, (float) $entry->lines->where('account_id', $this->accounts['cash']->id)->sum('credit'), 0.0001);
    }

    public function test_depreciation_runs_month_by_month_and_never_exceeds_the_cost(): void
    {
        $service = app(FixedAssetService::class);
        $asset = $service->createAsset($this->assetPayload(), $this->user->id);

        $summary = $service->runDueDepreciations(Carbon::parse('2026-06-30'), $this->entity->id, $this->user->id);
        $this->assertSame(6, $summary['processed']);
        $this->assertSame(0, $summary['failed']);
        $this->assertEqualsWithDelta(600.0, (float) $asset->fresh()->accumulated_depreciation, 0.0001);

        $service->runDueDepreciations(Carbon::parse('2027-06-30'), $this->entity->id, $this->user->id);
        $asset->refresh();
        $this->assertEqualsWithDelta(1200.0, (float) $asset->accumulated_depreciation, 0.0001);
        $this->assertSame('fully_depreciated', $asset->status->value);

        $again = $service->runDueDepreciations(Carbon::parse('2027-12-31'), $this->entity->id, $this->user->id);
        $this->assertSame(0, $again['processed']);
    }

    public function test_a_paused_asset_stops_depreciating(): void
    {
        $service = app(FixedAssetService::class);
        $asset = $service->createAsset($this->assetPayload(), $this->user->id);
        $service->togglePause($asset, $this->user->id);

        $summary = $service->runDueDepreciations(Carbon::parse('2026-06-30'), $this->entity->id, $this->user->id);

        $this->assertSame(0, $summary['processed']);
        $this->assertEqualsWithDelta(0.0, (float) $asset->fresh()->accumulated_depreciation, 0.0001);
    }

    public function test_disposal_at_book_value_clears_the_asset_and_the_accumulated_depreciation(): void
    {
        $service = app(FixedAssetService::class);
        $asset = $service->createAsset($this->assetPayload(), $this->user->id);
        $service->runDueDepreciations(Carbon::parse('2026-06-30'), $this->entity->id, $this->user->id);

        $disposed = $service->disposeAsset($asset->fresh(), [
            'disposal_date' => '2026-07-01',
            'disposal_amount' => 600,
            'proceeds_account_id' => $this->accounts['cash']->id,
        ], $this->user->id);

        $entry = JournalEntry::with('lines')->findOrFail($disposed->disposal_journal_entry_id);
        $this->assertEqualsWithDelta((float) $entry->total_debit, (float) $entry->total_credit, 0.0001);
        $this->assertEqualsWithDelta(1200.0, (float) $entry->lines->where('account_id', $this->accounts['fixed']->id)->sum('credit'), 0.0001);
        $this->assertEqualsWithDelta(600.0, (float) $entry->lines->where('account_id', $this->accounts['capital']->id)->sum('debit'), 0.0001);
        $this->assertSame('disposed', $disposed->status->value);
    }

    public function test_disposal_below_book_value_records_the_loss(): void
    {
        $service = app(FixedAssetService::class);
        $asset = $service->createAsset($this->assetPayload(), $this->user->id);
        $service->runDueDepreciations(Carbon::parse('2026-06-30'), $this->entity->id, $this->user->id);

        $disposed = $service->disposeAsset($asset->fresh(), [
            'disposal_date' => '2026-07-01',
            'disposal_amount' => 500,
            'proceeds_account_id' => $this->accounts['cash']->id,
            'gain_loss_account_id' => $this->accounts['expense']->id,
        ], $this->user->id);

        $entry = JournalEntry::with('lines')->findOrFail($disposed->disposal_journal_entry_id);
        $this->assertEqualsWithDelta((float) $entry->total_debit, (float) $entry->total_credit, 0.0001);
        $this->assertEqualsWithDelta(100.0, (float) $entry->lines->where('account_id', $this->accounts['expense']->id)->sum('debit'), 0.0001);
    }

    public function test_salvage_value_must_be_less_than_cost(): void
    {
        $this->expectException(ValidationException::class);
        app(FixedAssetService::class)->createAsset($this->assetPayload(['salvage_value' => 1200]), $this->user->id);
    }

    public function test_an_asset_with_opening_accumulated_depreciation_depreciates_the_remaining_amount_only(): void
    {
        $asset = app(FixedAssetService::class)->createAsset($this->assetPayload([
            'acquisition_type' => 'opening',
            'payment_account_id' => null,
            'opening_accumulated_depreciation' => 300,
            'useful_life_months' => 9,
        ]), $this->user->id);

        $this->assertNull($asset->acquisition_journal_entry_id);
        $this->assertEqualsWithDelta(900.0, (float) $asset->depreciations->sum('amount'), 0.0001);
        $this->assertCount(9, $asset->depreciations);
    }

    //------------------------- deferred revenue -------------------------

    protected function deferredRule(array $overrides = []): DeferredRevenueRule
    {
        return DeferredRevenueRule::create(array_merge([
            'entity_id' => $this->entity->id,
            'name' => 'رسوم دراسية مقدمة',
            'deferred_account_id' => $this->accounts['ap']->id,
            'revenue_account_id' => $this->accounts['revenue']->id,
            'journal_id' => $this->journal->id,
            'recognition_month' => 1,
            'recognition_day' => 28,
            'recognition_method' => 'monthly',
            'installment_months' => 12,
            'execution_mode' => RecognitionExecutionMode::AUTO_POST->value,
            'is_active' => true,
            'created_by' => $this->user->id,
        ], $overrides));
    }

    public function test_deferred_revenue_unwinds_the_whole_balance_over_the_cycle(): void
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($this->accounts['cash'], 1200), $this->credit($this->accounts['ap'], 1200)];
        $entry = $service->create($this->entryPayload($lines, ['entry_date' => '2026-01-01']), $lines, $this->user->id);
        $service->post($entry->id, $this->user->id);

        $rule = $this->deferredRule();
        $recognition = app(DeferredRevenueRecognitionService::class);

        $this->assertEqualsWithDelta(1200.0, $recognition->getAvailableDeferredBalance($rule), 0.0001);

        $first = $recognition->executeRule($rule, Carbon::parse('2026-02-01'), $this->user->id);
        $this->assertNotEmpty($first);

        $posted = JournalEntry::with('lines')->where('reference', 'like', 'DEF%')->get();
        $this->assertCount(1, $posted);
        $entryAmount = (float) $posted->first()->total_debit;
        $this->assertGreaterThan(0, $entryAmount);
        $this->assertEqualsWithDelta($entryAmount, (float) $posted->first()->lines->where('account_id', $this->accounts['revenue']->id)->sum('credit'), 0.0001);
        $this->assertEqualsWithDelta($entryAmount, (float) $posted->first()->lines->where('account_id', $this->accounts['ap']->id)->sum('debit'), 0.0001);

        // run the remaining installments of the cycle: the balance must reach zero and never go negative
        for ($month = 3; $month <= 12; $month++) {
            $recognition->executeRule($rule->fresh(), Carbon::parse(sprintf('2026-%02d-01', $month)), $this->user->id);
        }

        $this->assertEqualsWithDelta(0.0, $recognition->getAvailableDeferredBalance($rule->fresh()), 0.01);

        $recognised = (float) JournalEntry::where('reference', 'like', 'DEF%')->sum('total_debit');
        $this->assertEqualsWithDelta(1200.0, $recognised, 0.05);
    }

    public function test_deferred_revenue_without_a_balance_recognises_nothing(): void
    {
        $rule = $this->deferredRule();
        $this->assertEqualsWithDelta(0.0, app(DeferredRevenueRecognitionService::class)->getAvailableDeferredBalance($rule), 0.0001);
    }
}
