<?php

namespace Tests\Feature\Accounting;

use Carbon\Carbon;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Models\DeferredRevenueRule;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Services\DeferredRevenueRecognitionService;
use Modules\Accounting\Services\FixedAssetService;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\NewReportsService;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Services\PurchaseInvoiceService;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The four reports added on 2026-12-16: fixed asset register, depreciation
 * schedule, purchases & supplier payables, deferred revenue balances.
 *
 * Each report is tested on figures (the number the report shows must equal the
 * number the ledger holds), on the screen page, on the print page and on the
 * Excel export (a real .xlsx workbook, opened back with PhpSpreadsheet).
 */
class NewReportsTest extends AccountingTestCase
{
    protected static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // The report screens and exports are tested here; the permission
        // middleware itself is covered by the seeders and AccountingPagesTest.
        $this->withoutMiddleware(\Spatie\Permission\Middleware\PermissionMiddleware::class);
    }

    //------------------------- fixtures -------------------------

    protected function asset(array $overrides = []): \Modules\Accounting\Models\FixedAsset
    {
        return app(FixedAssetService::class)->createAsset(array_merge([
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
        ], $overrides), $this->user->id);
    }

    protected function postingRules(): void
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
    }

    protected function supplier(string $name = 'مورد الأثاث'): Supplier
    {
        return Supplier::create([
            'entity_id' => $this->entity->id,
            'code' => 'SUP-' . (++self::$seq),
            'name' => $name,
            'is_active' => true,
            'created_by' => $this->user->id,
        ]);
    }

    protected function purchase(array $overrides = []): PurchaseInvoice
    {
        $supplier = $this->supplier();
        $warehouse = Warehouse::create([
            'entity_id' => $this->entity->id, 'code' => 'WH-' . (++self::$seq), 'type' => 'main',
            'status' => 'active', 'created_by' => $this->user->id,
        ]);
        $warehouse->translateOrNew('ar')->name = 'المخزن الرئيسي';
        $warehouse->translateOrNew('en')->name = 'Main Warehouse';
        $warehouse->save();

        $category = \Modules\Inventory\Models\ItemCategory::create([
            'code' => 'CAT-' . (++self::$seq), 'status' => 'active', 'created_by' => $this->user->id,
        ]);
        $category->translateOrNew('ar')->name = 'قرطاسية';
        $category->translateOrNew('en')->name = 'Stationery';
        $category->save();

        $item = Item::create([
            'category_id' => $category->id, 'code' => 'ITM-' . (++self::$seq),
            'cost_price' => 10, 'selling_price' => 15, 'status' => 'active', 'created_by' => $this->user->id,
        ]);
        $item->translateOrNew('ar')->name = 'كتاب';
        $item->translateOrNew('en')->name = 'Book';
        $item->save();

        return app(PurchaseInvoiceService::class)->createInvoice(array_merge([
            'entity_id' => $this->entity->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'invoice_date' => '2026-03-05',
            'payment_type' => 'credit',
        ], $overrides), [
            ['item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10, 'unit_price' => 25],
        ], $this->user->id);
    }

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

    protected function deferRevenue(float $amount = 1200, string $date = '2026-01-01'): void
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($this->accounts['cash'], $amount), $this->credit($this->accounts['ap'], $amount)];
        $entry = $service->create($this->entryPayload($lines, ['entry_date' => $date]), $lines, $this->user->id);
        $service->post($entry->id, $this->user->id);
    }


    /** Post three monthly recognition runs (Jan, Feb, Mar 2026). */
    protected function recogniseThreeMonths(DeferredRevenueRule $rule): void
    {
        $service = app(DeferredRevenueRecognitionService::class);
        foreach (['2026-01-31', '2026-02-28', '2026-03-31'] as $date) {
            $service->executeRule($rule->fresh(), Carbon::parse($date), $this->user->id);
        }
    }

    /** Open a streamed .xlsx response back as a workbook. */
    protected function workbook($response): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';
        file_put_contents($path, $response->streamedContent());

        return IOFactory::load($path);
    }

    //==================================================================
    // 1. Fixed asset register
    //==================================================================

    public function test_register_figures_match_the_assets_after_partial_depreciation(): void
    {
        $asset = $this->asset();
        app(FixedAssetService::class)->runDueDepreciations(Carbon::parse('2026-06-30'), $this->entity->id, $this->user->id);

        $data = app(NewReportsService::class)->getFixedAssetRegisterData([
            'entity_id' => $this->entity->id,
            'to_date' => '2026-12-31',
        ]);

        $this->assertCount(1, $data['rows']);
        $row = $data['rows'][0];
        $this->assertEqualsWithDelta(1200.0, $row['cost'], 0.0001);
        $this->assertEqualsWithDelta(600.0, $row['accumulated'], 0.0001);
        $this->assertEqualsWithDelta(600.0, $row['net_book_value'], 0.0001);
        $this->assertEqualsWithDelta(100.0, $row['monthly_depreciation'], 0.0001);
        // six further installments (Jul-Dec) are due but not yet posted
        $this->assertEqualsWithDelta(600.0, $row['pending_due'], 0.0001);

        $this->assertEqualsWithDelta(1200.0, $data['summary']['cost'], 0.0001);
        $this->assertEqualsWithDelta(600.0, $data['summary']['net_book_value'], 0.0001);
        $this->assertEqualsWithDelta(600.0, $data['summary']['pending_due'], 0.0001);
        $this->assertSame($asset->id, $data['rows'][0]['asset']->id);
    }

    public function test_register_screen_and_print_render_the_asset_and_its_net_book_value(): void
    {
        $this->asset();
        app(FixedAssetService::class)->runDueDepreciations(Carbon::parse('2026-06-30'), $this->entity->id, $this->user->id);

        $this->get(route('accounting.reports.fixed-asset-register', ['entity_id' => $this->entity->id]))
            ->assertOk()
            ->assertSee('جهاز حاسوب')
            ->assertSee('600.00');

        $this->get(route('accounting.reports.fixed-asset-register.print', ['entity_id' => $this->entity->id]))
            ->assertOk()
            ->assertSee('جهاز حاسوب')
            ->assertSee('600.00')
            ->assertSee('landscape');
    }

    public function test_register_excel_export_is_a_real_workbook_with_the_asset_rows(): void
    {
        $this->asset();
        app(FixedAssetService::class)->runDueDepreciations(Carbon::parse('2026-06-30'), $this->entity->id, $this->user->id);

        $response = $this->get(route('accounting.reports.fixed-asset-register.export', ['entity_id' => $this->entity->id]));
        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));

        $sheet = $this->workbook($response)->getActiveSheet();
        $this->assertSame(__('Asset Code'), $sheet->getCell('A2')->getValue());
        $this->assertGreaterThanOrEqual(30, $sheet->getRowDimension(2)->getRowHeight());
        $this->assertTrue($sheet->getStyle('A2')->getAlignment()->getWrapText());
        $this->assertSame('جهاز حاسوب', $sheet->getCell('B3')->getValue());
        $this->assertEqualsWithDelta(1200.0, (float) $sheet->getCell('E3')->getValue(), 0.0001);
        $this->assertEqualsWithDelta(600.0, (float) $sheet->getCell('I3')->getValue(), 0.0001);
        $this->assertSame(__('Total'), $sheet->getCell('B4')->getValue());
        $this->assertEqualsWithDelta(1200.0, (float) $sheet->getCell('E4')->getValue(), 0.0001);
    }

    //==================================================================
    // 2. Depreciation schedule
    //==================================================================

    public function test_schedule_lists_the_installments_inside_the_period_with_the_running_balances(): void
    {
        $asset = $this->asset();
        app(FixedAssetService::class)->runDueDepreciations(Carbon::parse('2026-03-31'), $this->entity->id, $this->user->id);

        $data = app(NewReportsService::class)->getDepreciationScheduleData([
            'entity_id' => $this->entity->id,
            'from_date' => '2026-01-01',
            'to_date' => '2026-12-31',
        ]);

        $this->assertCount(12, $data['rows']);
        $this->assertEqualsWithDelta(1200.0, $data['summary']['total_amount'], 0.0001);
        $this->assertEqualsWithDelta(300.0, $data['summary']['posted_amount'], 0.0001);
        $this->assertEqualsWithDelta(900.0, $data['summary']['pending_amount'], 0.0001);

        $posted = collect($data['rows'])->where('status', 'posted')->sortBy('period_number')->values();
        $this->assertCount(3, $posted);
        $this->assertEqualsWithDelta(100.0, $posted[0]['accumulated_after'], 0.0001);
        $this->assertEqualsWithDelta(1100.0, $posted[0]['net_book_value_after'], 0.0001);
        $this->assertEqualsWithDelta(300.0, $posted[2]['accumulated_after'], 0.0001);
        $this->assertSame($asset->asset_code, $data['rows'][0]['asset_code']);

        // the period filter really narrows the schedule
        $narrow = app(NewReportsService::class)->getDepreciationScheduleData([
            'entity_id' => $this->entity->id,
            'from_date' => '2026-02-01',
            'to_date' => '2026-02-28',
        ]);
        $this->assertCount(1, $narrow['rows']);
        $this->assertEqualsWithDelta(100.0, $narrow['summary']['total_amount'], 0.0001);
    }

    public function test_schedule_screen_and_print_render_the_installments(): void
    {
        $this->asset();
        app(FixedAssetService::class)->runDueDepreciations(Carbon::parse('2026-03-31'), $this->entity->id, $this->user->id);

        $this->get(route('accounting.reports.depreciation-schedule', [
            'entity_id' => $this->entity->id, 'from_date' => '2026-01-01', 'to_date' => '2026-12-31',
        ]))->assertOk()->assertSee('جهاز حاسوب')->assertSee('1,200.00');

        $this->get(route('accounting.reports.depreciation-schedule.print', [
            'entity_id' => $this->entity->id, 'from_date' => '2026-01-01', 'to_date' => '2026-12-31',
        ]))->assertOk()->assertSee('جهاز حاسوب')->assertSee('landscape');
    }

    public function test_schedule_excel_export_is_a_real_workbook_with_the_installments(): void
    {
        $this->asset();
        app(FixedAssetService::class)->runDueDepreciations(Carbon::parse('2026-03-31'), $this->entity->id, $this->user->id);

        $response = $this->get(route('accounting.reports.depreciation-schedule.export', [
            'entity_id' => $this->entity->id, 'from_date' => '2026-01-01', 'to_date' => '2026-12-31',
        ]));
        $response->assertOk();

        $sheet = $this->workbook($response)->getActiveSheet();
        $this->assertSame(__('Period'), $sheet->getCell('A2')->getValue());
        $this->assertEqualsWithDelta(100.0, (float) $sheet->getCell('F3')->getValue(), 0.0001);
        // the status column must read like the print page, not the raw enum value
        $this->assertSame(__('Posted'), $sheet->getCell('I3')->getValue());
        $this->assertSame(__('Pending'), $sheet->getCell('I6')->getValue());
        // 12 installments start on row 3, so the totals row is 15
        $this->assertSame(__('Total'), $sheet->getCell('D15')->getValue());
        $this->assertEqualsWithDelta(1200.0, (float) $sheet->getCell('F15')->getValue(), 0.0001);
    }

    //==================================================================
    // 3. Purchases and supplier payables
    //==================================================================

    public function test_payables_report_shows_purchases_payments_and_the_supplier_balance(): void
    {
        $this->postingRules();
        $invoice = $this->purchase();

        app(PurchaseInvoiceService::class)->registerPayment($invoice->fresh(), [
            'amount' => 100, 'payment_date' => '2026-03-20',
            'payment_account_id' => $this->accounts['cash']->id,
        ], $this->user->id);

        $data = app(NewReportsService::class)->getPurchasesPayablesData([
            'entity_id' => $this->entity->id,
            'from_date' => '2026-01-01',
            'to_date' => '2026-12-31',
        ]);

        $this->assertCount(1, $data['rows']);
        $this->assertEqualsWithDelta(250.0, $data['summary']['total'], 0.0001);
        $this->assertEqualsWithDelta(100.0, $data['summary']['paid'], 0.0001);
        $this->assertEqualsWithDelta(150.0, $data['summary']['remaining'], 0.0001);
        $this->assertSame('partial', $data['rows'][0]['payment_status']);

        $this->assertCount(1, $data['suppliers']);
        $this->assertEqualsWithDelta(150.0, $data['suppliers'][0]['remaining'], 0.0001);
        $this->assertEqualsWithDelta(250.0, $data['suppliers'][0]['total'], 0.0001);
        $this->assertSame($invoice->invoice_number, $data['rows'][0]['invoice_number']);
    }

    public function test_payables_screen_and_print_render_the_supplier_and_the_remaining_balance(): void
    {
        $this->postingRules();
        $invoice = $this->purchase();

        $this->get(route('accounting.reports.purchases-payables', ['entity_id' => $this->entity->id]))
            ->assertOk()
            ->assertSee('مورد الأثاث')
            ->assertSee($invoice->invoice_number)
            ->assertSee('250.00');

        $this->get(route('accounting.reports.purchases-payables.print', ['entity_id' => $this->entity->id]))
            ->assertOk()
            ->assertSee('مورد الأثاث')
            ->assertSee($invoice->invoice_number)
            ->assertSee('landscape');
    }

    public function test_payables_excel_export_is_a_real_workbook_with_the_invoice_and_supplier_totals(): void
    {
        $this->postingRules();
        $invoice = $this->purchase();

        $response = $this->get(route('accounting.reports.purchases-payables.export', ['entity_id' => $this->entity->id]));
        $response->assertOk();

        $sheet = $this->workbook($response)->getActiveSheet();
        $this->assertSame(__('Invoice Number'), $sheet->getCell('A2')->getValue());
        $this->assertSame($invoice->invoice_number, $sheet->getCell('A3')->getValue());
        $this->assertEqualsWithDelta(250.0, (float) $sheet->getCell('I3')->getValue(), 0.0001);
        $this->assertEqualsWithDelta(250.0, (float) $sheet->getCell('K3')->getValue(), 0.0001);
        $this->assertSame(__('Total'), $sheet->getCell('C4')->getValue());
        $this->assertEqualsWithDelta(250.0, (float) $sheet->getCell('I4')->getValue(), 0.0001);

        // the supplier balances table follows in the same sheet
        $this->assertSame(__('Supplier Payables'), $sheet->getCell('A6')->getValue());
        $this->assertSame(__('Supplier'), $sheet->getCell('B7')->getValue());
        $this->assertSame('مورد الأثاث', $sheet->getCell('B8')->getValue());
        $this->assertEqualsWithDelta(250.0, (float) $sheet->getCell('D8')->getValue(), 0.0001);
        $this->assertEqualsWithDelta(250.0, (float) $sheet->getCell('F8')->getValue(), 0.0001);
        $this->assertSame(__('Total Payables'), $sheet->getCell('B9')->getValue());
    }

    //==================================================================
    // 4. Deferred revenue balances
    //==================================================================

    public function test_deferred_revenue_report_splits_recognised_from_remaining(): void
    {
        $this->deferRevenue(1200);
        $rule = $this->deferredRule();

        $this->recogniseThreeMonths($rule);

        $data = app(NewReportsService::class)->getDeferredRevenueData([
            'entity_id' => $this->entity->id,
            'to_date' => '2026-03-31',
        ]);

        $this->assertCount(1, $data['rows']);
        $row = $data['rows'][0];
        $this->assertSame($rule->id, $row['rule']->id);
        $this->assertEqualsWithDelta(300.0, $row['recognised_amount'], 0.0001);
        $this->assertEqualsWithDelta(900.0, $row['balance'], 0.0001);
        $this->assertEqualsWithDelta(1200.0, $row['original_amount'], 0.0001);
        $this->assertSame(3, $row['runs_count']);
        $this->assertSame(9, $row['remaining_months']);
        $this->assertEqualsWithDelta(100.0, $row['next_amount'], 0.0001);

        $this->assertEqualsWithDelta(900.0, $data['summary']['balance'], 0.0001);
        $this->assertEqualsWithDelta(300.0, $data['summary']['recognised_amount'], 0.0001);
    }

    public function test_deferred_revenue_screen_and_print_render_the_rule_and_the_balance(): void
    {
        $this->deferRevenue(1200);
        $this->recogniseThreeMonths($this->deferredRule());

        $this->get(route('accounting.reports.deferred-revenue', ['entity_id' => $this->entity->id, 'to_date' => '2026-03-31']))
            ->assertOk()
            ->assertSee('رسوم دراسية مقدمة')
            ->assertSee('900.00');

        $this->get(route('accounting.reports.deferred-revenue.print', ['entity_id' => $this->entity->id, 'to_date' => '2026-03-31']))
            ->assertOk()
            ->assertSee('رسوم دراسية مقدمة')
            ->assertSee('landscape');
    }

    public function test_deferred_revenue_excel_export_is_a_real_workbook_with_the_balance(): void
    {
        $this->deferRevenue(1200);
        $this->recogniseThreeMonths($this->deferredRule());

        $response = $this->get(route('accounting.reports.deferred-revenue.export', [
            'entity_id' => $this->entity->id, 'to_date' => '2026-03-31',
        ]));
        $response->assertOk();

        $sheet = $this->workbook($response)->getActiveSheet();
        $this->assertSame(__('Rule'), $sheet->getCell('A2')->getValue());
        $this->assertSame('رسوم دراسية مقدمة', $sheet->getCell('A3')->getValue());
        $this->assertEqualsWithDelta(300.0, (float) $sheet->getCell('H3')->getValue(), 0.0001);
        $this->assertEqualsWithDelta(900.0, (float) $sheet->getCell('I3')->getValue(), 0.0001);
    }

    public function test_two_rules_on_the_same_deferred_account_do_not_double_count_the_balance(): void
    {
        $this->deferRevenue(1200);
        $first = $this->deferredRule(['name' => 'رسوم الفصل الأول']);
        $second = $this->deferredRule(['name' => 'رسوم الفصل الثاني']);
        app(DeferredRevenueRecognitionService::class)->executeRule($first, Carbon::parse('2026-01-31'), $this->user->id);

        $data = app(NewReportsService::class)->getDeferredRevenueData([
            'entity_id' => $this->entity->id,
            'to_date' => '2026-01-31',
        ]);

        $this->assertCount(2, $data['rows']);
        // one installment of 100 was recognised, so the account holds 1,100
        $this->assertEqualsWithDelta(1100.0, $data['rows'][0]['balance'], 0.0001);
        $this->assertEqualsWithDelta(1100.0, $data['rows'][1]['balance'], 0.0001);
        // the account balance is counted once in the total, not once per rule
        $this->assertEqualsWithDelta(1100.0, $data['summary']['balance'], 0.0001);
        $this->assertSame(1, $data['summary']['accounts_count']);
        $this->assertCount(1, $data['summary']['shared_accounts']);
        $this->assertSame(2, $data['summary']['shared_accounts'][0]['rules']);
        // the original amount is the balance the rule started from, not balance + recognised
        $this->assertEqualsWithDelta(1200.0, $data['rows'][0]['original_amount'], 0.0001);
        $this->assertSame($second->id, $data['rows'][1]['rule']->id);
    }

    //==================================================================
    // Excel export is not a renamed CSV
    //==================================================================

    public function test_every_export_is_an_xlsx_zip_package_not_a_csv(): void
    {
        $this->asset();

        foreach ([
            'accounting.reports.fixed-asset-register.export',
            'accounting.reports.depreciation-schedule.export',
            'accounting.reports.purchases-payables.export',
            'accounting.reports.deferred-revenue.export',
        ] as $route) {
            $response = $this->get(route($route, ['entity_id' => $this->entity->id]));
            $response->assertOk();
            $body = $response->streamedContent();
            $this->assertSame('PK', substr($body, 0, 2), $route . ' must be a real .xlsx (zip) package');
            $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
        }
    }
}
