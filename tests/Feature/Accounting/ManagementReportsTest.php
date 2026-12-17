<?php

namespace Tests\Feature\Accounting;

use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\ManagementReportsService;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemCategory;
use Modules\Inventory\Models\ItemStock;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Services\PurchaseInvoiceService;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The three management reports added on 2026-12-16: aging, item card /
 * stock movement, and the manager dashboard. No tax is assumed anywhere.
 */
class ManagementReportsTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // the screens and exports are tested here; permission middleware is covered elsewhere
        $this->withoutMiddleware(\Spatie\Permission\Middleware\PermissionMiddleware::class);
    }

    /** Point the four purchase routing rules at the test chart so invoices post. */
    protected function postingRules(): void
    {
        app(\Modules\Accounting\Services\PostingRuleService::class)->ensureDefaultRulesForEntity($this->entity->id);

        $map = [
            \Modules\Accounting\Services\PostingRuleService::RULE_PURCHASE_CREDIT => [$this->accounts['inventory']->id, $this->accounts['ap']->id],
            \Modules\Accounting\Services\PostingRuleService::RULE_PURCHASE_CASH => [$this->accounts['inventory']->id, $this->accounts['cash']->id],
            \Modules\Accounting\Services\PostingRuleService::RULE_PURCHASE_DISCOUNT => [$this->accounts['ap']->id, $this->accounts['revenue']->id],
            \Modules\Accounting\Services\PostingRuleService::RULE_SUPPLIER_PAYMENT => [$this->accounts['ap']->id, $this->accounts['cash']->id],
        ];

        foreach ($map as $key => [$debit, $credit]) {
            \Modules\Accounting\Models\PostingRule::where('entity_id', $this->entity->id)->where('rule_key', $key)->update([
                'debit_account_id' => $debit, 'credit_account_id' => $credit,
                'journal_id' => $this->journal->id, 'auto_post' => true, 'is_active' => true,
            ]);
        }
    }

    protected function supplierNamed(string $name, string $code): Supplier
    {
        return Supplier::create([
            'entity_id' => $this->entity->id,
            'code' => $code,
            'name' => $name,
            'is_active' => true,
            'created_by' => $this->user->id,
        ]);
    }

    protected function warehouse(): Warehouse
    {
        $warehouse = Warehouse::first();
        if (!$warehouse) {
            $warehouse = Warehouse::create([
                'entity_id' => $this->entity->id, 'code' => 'WH-AG', 'type' => 'main',
                'status' => 'active', 'created_by' => $this->user->id,
            ]);
            $warehouse->translateOrNew('ar')->name = 'المخزن الرئيسي';
            $warehouse->translateOrNew('en')->name = 'Main Warehouse';
            $warehouse->save();
        }

        return $warehouse;
    }

    protected function item(): Item
    {
        $item = Item::first();
        if ($item) {
            return $item;
        }

        $category = ItemCategory::create(['code' => 'CAT-AG', 'status' => 'active', 'created_by' => $this->user->id]);
        $category->translateOrNew('ar')->name = 'قرطاسية';
        $category->translateOrNew('en')->name = 'Stationery';
        $category->save();

        $item = Item::create([
            'category_id' => $category->id, 'code' => 'ITM-AG', 'cost_price' => 10,
            'selling_price' => 15, 'status' => 'active', 'created_by' => $this->user->id,
        ]);
        $item->translateOrNew('ar')->name = 'كتاب';
        $item->translateOrNew('en')->name = 'Book';
        $item->save();

        return $item;
    }

    protected function invoiceFor(Supplier $supplier, array $overrides = [], float $qty = 10, float $price = 25): PurchaseInvoice
    {
        $warehouse = $this->warehouse();
        $item = $this->item();

        return app(PurchaseInvoiceService::class)->createInvoice(array_merge([
            'entity_id' => $this->entity->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'invoice_date' => '2026-03-05',
            'payment_type' => 'credit',
        ], $overrides), [
            ['item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => $qty, 'unit_price' => $price],
        ], $this->user->id);
    }

    protected function workbook($response): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';
        file_put_contents($path, $response->streamedContent());

        return IOFactory::load($path);
    }

    protected function sheetValues($response): array
    {
        $values = [];
        foreach ($this->workbook($response)->getActiveSheet()->toArray() as $row) {
            $values = array_merge($values, $row);
        }

        return $values;
    }

    //==================================================================
    // 1. Aging
    //==================================================================

    public function test_payables_are_bucketed_by_days_past_due(): void
    {
        $this->postingRules();
        $old = $this->supplierNamed('مورد قديم', 'SUP-OLD');
        $new = $this->supplierNamed('مورد جديد', 'SUP-NEW');

        // 100 days overdue on 2026-06-30 (due 2026-03-22)
        $this->invoiceFor($old, ['invoice_date' => '2026-03-01', 'due_date' => '2026-03-22']);
        // 45 days overdue (due 2026-05-16)
        $this->invoiceFor($new, ['invoice_date' => '2026-04-25', 'due_date' => '2026-05-16']);
        // not due yet (due 2026-12-01)
        $this->invoiceFor($new, ['invoice_date' => '2026-06-01', 'due_date' => '2026-12-01']);

        $data = app(ManagementReportsService::class)->getAgingData([
            'entity_id' => $this->entity->id,
            'as_of' => '2026-06-30',
        ]);

        $this->assertCount(3, $data['payables']['rows']);
        $this->assertEqualsWithDelta(250.0, $data['payables']['buckets']['over_90'], 0.0001);
        $this->assertEqualsWithDelta(250.0, $data['payables']['buckets']['d31_60'], 0.0001);
        $this->assertEqualsWithDelta(250.0, $data['payables']['buckets']['current'], 0.0001);
        $this->assertEqualsWithDelta(750.0, $data['payables']['total'], 0.0001);
        $this->assertEqualsWithDelta(500.0, $data['payables']['overdue'], 0.0001);
        $this->assertCount(2, $data['payables']['suppliers']);

        // the ledger side must equal the documents when every purchase is posted
        $this->assertEqualsWithDelta(750.0, $data['reconciliation']['payable_ledger'], 0.0001);
    }

    public function test_receivables_are_aged_from_the_ledger_and_credits_settle_the_oldest_items(): void
    {
        $service = app(JournalEntryService::class);
        $post = function (array $lines, string $date) use ($service) {
            $entry = $service->create($this->entryPayload($lines, ['entry_date' => $date]), $lines, $this->user->id);

            return $service->post($entry->id, $this->user->id);
        };

        $post([$this->debit($this->accounts['ar'], 400), $this->credit($this->accounts['revenue'], 400)], '2026-01-10');
        $post([$this->debit($this->accounts['ar'], 300), $this->credit($this->accounts['revenue'], 300)], '2026-05-01');
        $post([$this->debit($this->accounts['cash'], 400), $this->credit($this->accounts['ar'], 400)], '2026-06-20');

        $data = app(ManagementReportsService::class)->getAgingData([
            'entity_id' => $this->entity->id,
            'as_of' => '2026-06-30',
        ]);

        $this->assertCount(1, $data['receivables']['rows']);
        $this->assertEqualsWithDelta(300.0, $data['receivables']['total'], 0.0001);
        $this->assertEqualsWithDelta(300.0, $data['receivables']['buckets']['d31_60'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $data['receivables']['buckets']['over_90'], 0.0001);
        $this->assertEqualsWithDelta(300.0, $data['reconciliation']['receivable_ledger'], 0.0001);
    }

    public function test_aging_screen_print_and_excel_render(): void
    {
        $this->postingRules();
        $supplier = $this->supplierNamed('مورد الأثاث', 'SUP-AG1');
        $this->invoiceFor($supplier, ['invoice_date' => '2026-03-01', 'due_date' => '2026-03-22']);

        $this->get(route('accounting.reports.aging', ['entity_id' => $this->entity->id, 'as_of' => '2026-06-30']))
            ->assertOk()
            ->assertSee('مورد الأثاث')
            ->assertSee('250.00');

        $this->get(route('accounting.reports.aging.print', ['entity_id' => $this->entity->id, 'as_of' => '2026-06-30']))
            ->assertOk()
            ->assertSee('مورد الأثاث')
            ->assertSee('landscape');

        $response = $this->get(route('accounting.reports.aging.export', ['entity_id' => $this->entity->id, 'as_of' => '2026-06-30']));
        $response->assertOk();
        $this->assertSame('PK', substr($response->streamedContent(), 0, 2));

        $values = $this->sheetValues($response);
        $flat = implode(' | ', array_map(fn ($v) => (string) $v, $values));
        $this->assertStringContainsString(__('Payables by supplier'), $flat);
        $this->assertStringContainsString('مورد الأثاث', $flat);
        $this->assertStringContainsString(__('Over 90 days'), $flat);
    }

    //==================================================================
    // 2. Item card
    //==================================================================

    public function test_item_card_splits_opening_from_period_movements_and_reconciles_the_recorded_stock(): void
    {
        $this->postingRules();
        $supplier = $this->supplierNamed('مورد الأثاث', 'SUP-IC1');

        $this->invoiceFor($supplier, ['invoice_date' => '2026-02-10'], 10, 20);
        $this->invoiceFor($supplier, ['invoice_date' => '2026-03-10'], 5, 30);

        $data = app(ManagementReportsService::class)->getItemCardData([
            'entity_id' => $this->entity->id,
            'from_date' => '2026-03-01',
            'to_date' => '2026-03-31',
        ]);

        $this->assertCount(1, $data['rows']);
        $row = $data['rows'][0];
        $this->assertEqualsWithDelta(10.0, $row['opening_qty'], 0.0001);
        $this->assertEqualsWithDelta(5.0, $row['in_qty'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $row['out_qty'], 0.0001);
        $this->assertEqualsWithDelta(15.0, $row['closing_qty'], 0.0001);
        $this->assertEqualsWithDelta(150.0, $row['in_amount'], 0.0001);
        $this->assertEqualsWithDelta(30.0, $row['average_price'], 0.0001);
        $this->assertEqualsWithDelta(15.0, $row['recorded_qty'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $row['difference'], 0.0001);

        $this->assertCount(1, $data['movements']);
        $this->assertEqualsWithDelta(15.0, $data['movements'][0]['balance_qty'], 0.0001);
        $this->assertEqualsWithDelta(150.0, $data['summary']['in_amount'], 0.0001);
    }

    public function test_item_card_reports_a_difference_instead_of_hiding_it(): void
    {
        $this->postingRules();
        $supplier = $this->supplierNamed('مورد الأثاث', 'SUP-IC2');
        $this->invoiceFor($supplier, ['invoice_date' => '2026-03-10'], 5, 30);

        // someone adjusted the stock table by hand, with no document behind it
        ItemStock::query()->where('item_id', $this->item()->id)->update(['quantity' => 7]);

        $data = app(ManagementReportsService::class)->getItemCardData([
            'entity_id' => $this->entity->id,
            'from_date' => '2026-03-01',
            'to_date' => '2026-03-31',
        ]);

        $this->assertEqualsWithDelta(2.0, $data['rows'][0]['difference'], 0.0001);
        $this->assertEqualsWithDelta(2.0, $data['summary']['difference'], 0.0001);
    }

    public function test_item_card_screen_print_and_excel_render(): void
    {
        $this->postingRules();
        $supplier = $this->supplierNamed('مورد الأثاث', 'SUP-IC3');
        $this->invoiceFor($supplier, ['invoice_date' => '2026-03-10'], 5, 30);

        $this->get(route('accounting.reports.item-card', ['entity_id' => $this->entity->id, 'from_date' => '2026-03-01', 'to_date' => '2026-03-31']))
            ->assertOk()
            ->assertSee('كتاب')
            ->assertSee('150.00');

        $this->get(route('accounting.reports.item-card.print', ['entity_id' => $this->entity->id, 'from_date' => '2026-03-01', 'to_date' => '2026-03-31']))
            ->assertOk()
            ->assertSee('كتاب')
            ->assertSee('landscape');

        $response = $this->get(route('accounting.reports.item-card.export', ['entity_id' => $this->entity->id, 'from_date' => '2026-03-01', 'to_date' => '2026-03-31']));
        $response->assertOk();

        $sheet = $this->workbook($response)->getActiveSheet();
        $this->assertSame(__('Item Code'), $sheet->getCell('A2')->getValue());
        $this->assertSame('ITM-AG', $sheet->getCell('A3')->getValue());
        $this->assertEqualsWithDelta(5.0, (float) $sheet->getCell('D3')->getValue(), 0.0001);
        $this->assertEqualsWithDelta(5.0, (float) $sheet->getCell('F3')->getValue(), 0.0001);
    }

    //==================================================================
    // 3. Manager dashboard
    //==================================================================

    public function test_manager_dashboard_adds_cash_receivables_payables_and_month_expenses(): void
    {
        $this->postingRules();
        $this->makeCashAccount($this->accounts['cash']);
        $supplier = $this->supplierNamed('مورد الأثاث', 'SUP-MD1');
        $this->invoiceFor($supplier, ['invoice_date' => '2026-06-05'], 10, 25);

        $service = app(JournalEntryService::class);
        $revenue = [$this->debit($this->accounts['ar'], 900), $this->credit($this->accounts['revenue'], 900)];
        $entry = $service->create($this->entryPayload($revenue, ['entry_date' => '2026-06-10']), $revenue, $this->user->id);
        $service->post($entry->id, $this->user->id);

        $expense = [$this->debit($this->accounts['expense'], 300), $this->credit($this->accounts['cash'], 300)];
        $entry = $service->create($this->entryPayload($expense, ['entry_date' => '2026-06-12']), $expense, $this->user->id);
        $service->post($entry->id, $this->user->id);

        $data = app(ManagementReportsService::class)->getManagerDashboardData([
            'entity_id' => $this->entity->id,
            'as_of' => '2026-06-30',
        ]);

        $this->assertEqualsWithDelta(-300.0, $data['cash']['total'], 0.0001);
        $this->assertEqualsWithDelta(900.0, $data['receivables'], 0.0001);
        $this->assertEqualsWithDelta(250.0, $data['payables'], 0.0001);
        $this->assertEqualsWithDelta(900.0, $data['month']['revenue'], 0.0001);
        $this->assertEqualsWithDelta(300.0, $data['month']['expenses'], 0.0001);
        $this->assertEqualsWithDelta(600.0, $data['month']['net'], 0.0001);
        $this->assertSame('2026-06', substr($data['month']['from_date'], 0, 7));
        $this->assertCount(1, $data['top_expenses']);
        $this->assertEqualsWithDelta(300.0, $data['top_expenses'][0]['amount'], 0.0001);
    }

    public function test_manager_dashboard_screen_and_excel_render(): void
    {
        $this->postingRules();
        $this->makeCashAccount($this->accounts['cash']);
        $this->invoiceFor($this->supplierNamed('مورد الأثاث', 'SUP-MD3'), ['invoice_date' => '2026-06-05'], 10, 25);

        $this->get(route('accounting.reports.manager-dashboard', ['entity_id' => $this->entity->id, 'as_of' => '2026-06-30']))
            ->assertOk()
            ->assertSee(__('Cash and banks'))
            ->assertSee(__('Payables'));

        $response = $this->get(route('accounting.reports.manager-dashboard.export', ['entity_id' => $this->entity->id, 'as_of' => '2026-06-30']));
        $response->assertOk();

        $sheet = $this->workbook($response)->getActiveSheet();
        $this->assertSame(__('Indicator'), $sheet->getCell('A2')->getValue());
        $this->assertSame(__('Payables'), $sheet->getCell('A5')->getValue());
        $this->assertEqualsWithDelta(250.0, (float) $sheet->getCell('B5')->getValue(), 0.0001);

        $values = $this->sheetValues($response);
        $flat = implode(' | ', array_map(fn ($v) => (string) $v, $values));
        $this->assertStringContainsString(__('Cash and banks'), $flat);
        $this->assertStringContainsString(__('Top expense accounts this month'), $flat);
    }

    public function test_no_tax_is_assumed_in_the_new_reports(): void
    {
        $this->postingRules();
        $supplier = $this->supplierNamed('مورد الأثاث', 'SUP-TAX');
        $invoice = $this->invoiceFor($supplier, ['invoice_date' => '2026-06-05'], 10, 25);

        $this->assertEqualsWithDelta(250.0, (float) $invoice->total_amount, 0.0001);
        $this->assertArrayNotHasKey('tax_amount', $invoice->getAttributes());

        $data = app(ManagementReportsService::class)->getAgingData([
            'entity_id' => $this->entity->id,
            'as_of' => '2026-06-30',
        ]);
        $this->assertEqualsWithDelta(250.0, $data['payables']['total'], 0.0001);
    }
}
