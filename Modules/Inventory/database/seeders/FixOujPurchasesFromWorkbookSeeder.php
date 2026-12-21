<?php

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Repairs the imported Ouj purchases from the old-system workbook, without touching any journal entry:
 *  - creates the Abu Fteira / Zahra warehouses (linked to their inventory accounts);
 *  - puts every purchase line in the warehouse the workbook names;
 *  - links lines to items by the workbook item code when they were left unlinked;
 *  - soft-deletes invoices that are drafts in the workbook (they were never posted);
 *  - links invoices and fixed assets to their imported journal entries;
 *  - rebuilds item_stock from the purchase lines (it was derived only from them).
 *
 * Touches only: warehouses, warehouse_translations, inventory_purchase_invoices, inventory_purchase_invoice_items,
 * item_stock, accounting_fixed_assets.acquisition_journal_entry_id. Never students, academic data or journal entries.
 *
 * Dry run (shows the report, then rolls everything back):
 *   FIX_OUJ_DRY_RUN=1 php artisan db:seed --class="Modules\Inventory\Database\Seeders\FixOujPurchasesFromWorkbookSeeder" --force
 * Real run:
 *   php artisan db:seed --class="Modules\Inventory\Database\Seeders\FixOujPurchasesFromWorkbookSeeder" --force
 */
class FixOujPurchasesFromWorkbookSeeder extends Seeder
{
    private const FILES = [
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم (1).xlsx',
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم.xlsx',
    ];

    /** Workbook warehouse label => [code, inventory account code|null, branch name (ar, partial)|null, ar, en]. */
    private const WAREHOUSES = [
        'Stores - MW' => ['WH-OUJ-STR', null, null, null, null],
        'المخزن الرئيسي للمشتريات - Main Inventory for Purchases WH - MW' => ['WH-OUJ-PUR', '1114141005', null, null, null],
        'المخزن الرئيسي للملابس - Main Inventory for Uniform WH - MW' => ['WH-OUJ-UNI', '1114111001', null, null, null],
        'مخزن ابو فطيرة - Abu Fteira WH - MW' => ['WH-OUJ-ABF', '1114141002', 'فطيرة', 'مخزن أبو فطيرة', 'Abu Fteira WH'],
        'مخزن الزهراء - Zahra WH - MW' => ['WH-OUJ-ZHR', '1114141004', 'الزهراء', 'مخزن الزهراء', 'Zahra WH'],
    ];

    /** @var array<string, int|float|string> */
    public array $report = [];

    public function run(): void
    {
        $dryRun = filter_var(getenv('FIX_OUJ_DRY_RUN') ?: false, FILTER_VALIDATE_BOOL);

        DB::beginTransaction();
        try {
            $this->apply(true);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->command?->table(['step', 'result'], collect($this->report)->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->command?->{$dryRun ? 'warn' : 'info'}($dryRun ? 'DRY RUN: nothing was saved.' : 'Done: changes saved.');
    }

    /**
     * Runs every step inside the caller's transaction. $checkStock = false when the purchases were just
     * re-imported (ImportOujLatestAccountingSeeder), so stock is rebuilt from them by definition.
     */
    public function apply(bool $checkStock = true): void
    {
        $file = collect(self::FILES)->map(fn ($f) => base_path($f))->first(fn ($f) => is_file($f))
            ?? throw new RuntimeException('Workbook not found in file/.');

        $reader = IOFactory::createReaderForFile($file);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly(['فواتير المشتريات', 'أصناف المشتريات']);
        $book = $reader->load($file);
        $rows = function (string $sheet) use ($book): array {
            $data = $book->getSheetByName($sheet)->toArray(null, true, false, false);
            array_shift($data);

            return array_values(array_filter($data, fn ($r) => trim((string) ($r[0] ?? '')) !== ''));
        };
        $invoiceRows = $rows('فواتير المشتريات');
        $lineRows = $rows('أصناف المشتريات');

        $debitBefore = (string) DB::table('journal_entry_lines')->sum('debit');

        if ($checkStock) {
            $this->assertStockCameOnlyFromPurchases();
        }
        $warehouseIds = $this->ensureWarehouses();
        $this->softDeleteDrafts($invoiceRows);
        $this->fixLines($lineRows, $warehouseIds);
        $this->linkJournalEntries();
        $this->rebuildStock();
        if ((string) DB::table('journal_entry_lines')->sum('debit') !== $debitBefore) {
            throw new RuntimeException('Journal entries changed; aborting.');
        }
        $this->report['stock_by_warehouse'] = DB::table('item_stock as s')->join('warehouses as w', 'w.id', 's.warehouse_id')
            ->groupBy('w.code')->selectRaw('w.code, round(sum(s.quantity), 3) q')->pluck('q', 'code')->toJson();
    }

    /** Refuse to rebuild stock if anything other than purchase lines has moved it (real movements would be lost). */
    private function assertStockCameOnlyFromPurchases(): void
    {
        $stock = DB::table('item_stock')->groupBy('item_id')->selectRaw('item_id, sum(quantity) q')->pluck('q', 'item_id');
        $bought = DB::table('inventory_purchase_invoice_items as l')->join('inventory_purchase_invoices as i', 'i.id', 'l.purchase_invoice_id')
            ->whereNull('i.deleted_at')->whereNotNull('l.item_id')->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.quantity) q')->pluck('q', 'item_id');
        $diff = $stock->filter(fn ($q, $id) => abs((float) $q - (float) ($bought[$id] ?? 0)) > 0.001)->keys();
        if ($diff->isNotEmpty()) {
            throw new RuntimeException('Stock of ' . $diff->count() . ' items does not come only from purchases (e.g. item ids ' . $diff->take(10)->implode(', ') . '). Aborting so real stock movements are not lost.');
        }
    }

    /** @return array<string, int> workbook label => warehouse id */
    private function ensureWarehouses(): array
    {
        $entityId = (int) DB::table('warehouses')->where('code', 'WH-OUJ-PUR')->value('entity_id');
        $ids = [];
        foreach (self::WAREHOUSES as $label => [$code, $accCode, $branchName, $ar, $en]) {
            $branchId = $branchName ? DB::table('nursery_branch_translations')->where('locale', 'ar')->where('name', 'like', "%{$branchName}%")->value('nursery_branch_id') : null;
            $accountId = $accCode ? DB::table('accounts')->where('code', $accCode)->where('entity_id', $entityId)->value('id') : null;
            if ($accCode && ! $accountId) {
                throw new RuntimeException("Account {$accCode} not found.");
            }
            $id = DB::table('warehouses')->where('code', $code)->value('id');
            if (! $id) {
                $id = DB::table('warehouses')->insertGetId([
                    'entity_id' => $entityId, 'branch_id' => $branchId, 'account_id' => $accountId, 'code' => $code,
                    'type' => 'branch', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach (['ar' => $ar, 'en' => $en] as $locale => $name) {
                    DB::table('warehouse_translations')->insert(['warehouse_id' => $id, 'locale' => $locale, 'name' => $name, 'description' => $label]);
                }
                $this->report['warehouses_created'] = ($this->report['warehouses_created'] ?? 0) + 1;
            } elseif ($accountId) {
                DB::table('warehouses')->where('id', $id)->whereNull('account_id')->update(['account_id' => $accountId]);
            }
            $ids[$label] = (int) $id;
        }

        return $ids;
    }

    private function softDeleteDrafts(array $invoiceRows): void
    {
        $drafts = [];
        foreach ($invoiceRows as $r) {
            if (trim((string) ($r[24] ?? '')) === 'مسودة') {
                $drafts[] = trim((string) $r[0]);
            }
        }
        $this->report['draft_invoices_removed'] = DB::table('inventory_purchase_invoices')
            ->whereIn('invoice_number', $drafts)->whereNull('deleted_at')->whereNull('journal_entry_id')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    private function fixLines(array $lineRows, array $warehouseIds): void
    {
        $byInvoice = [];
        foreach ($lineRows as $r) {
            if (trim((string) ($r[21] ?? '')) === 'معتمد') {
                $byInvoice[trim((string) $r[0])][] = $r;
            }
        }
        $norm = fn ($v) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $v)));
        $lookup = [];
        foreach (DB::table('items')->whereNull('deleted_at')->get(['id', 'code', 'barcode']) as $item) {
            foreach ([$item->code, $item->barcode] as $k) {
                if ($norm($k) !== '') {
                    $lookup[$norm($k)] ??= (int) $item->id;
                }
            }
        }
        foreach (DB::table('item_translations')->get(['item_id', 'name']) as $tr) {
            if ($norm($tr->name) !== '') {
                $lookup[$norm($tr->name)] ??= (int) $tr->item_id;
            }
        }
        $invoices = DB::table('inventory_purchase_invoices')->whereNull('deleted_at')->pluck('id', 'invoice_number');

        $set = $items = 0;
        foreach ($invoices as $number => $invoiceId) {
            $xl = $byInvoice[$number] ?? null;
            $db = DB::table('inventory_purchase_invoice_items')->where('purchase_invoice_id', $invoiceId)->orderBy('id')->get();
            if (! $xl || count($xl) !== $db->count()) {
                throw new RuntimeException("Invoice {$number}: workbook lines do not match the database.");
            }
            foreach ($db as $i => $line) {
                $x = $xl[$i];
                if (abs(round((float) $x[8], 3) - round((float) $line->quantity, 3)) > 0.0005 || abs(round((float) $x[15], 3) - round((float) $line->line_total, 3)) > 0.0005) {
                    throw new RuntimeException("Invoice {$number} line " . ($i + 1) . ': quantity/total differ from the workbook.');
                }
                $label = trim((string) $x[16]);
                $warehouseId = $warehouseIds[$label] ?? throw new RuntimeException("Unknown warehouse [{$label}] on {$number}.");
                $update = [];
                if ((int) $line->warehouse_id !== $warehouseId) {
                    $update['warehouse_id'] = $warehouseId;
                    $set++;
                }
                $itemId = null;
                foreach ([$x[4], $x[5], $x[7], $line->description] as $candidate) {
                    if ($itemId = $lookup[$norm($candidate)] ?? null) {
                        break;
                    }
                }
                if (! $line->item_id && $itemId) {
                    $update['item_id'] = $itemId;
                    $items++;
                }
                if ($update) {
                    DB::table('inventory_purchase_invoice_items')->where('id', $line->id)->update($update + ['updated_at' => now()]);
                }
            }
        }
        $this->report['lines_warehouse_set'] = $set;
        $this->report['lines_item_linked'] = $items;
        $this->report['lines_still_without_item'] = DB::table('inventory_purchase_invoice_items as l')
            ->join('inventory_purchase_invoices as i', 'i.id', 'l.purchase_invoice_id')->whereNull('i.deleted_at')->whereNull('l.item_id')->count();
    }

    private function linkJournalEntries(): void
    {
        $entries = DB::table('journal_entries')->whereNull('deleted_at')->where('entry_number', 'like', 'ACC-PINV-%')->pluck('id', 'entry_number');
        $n = 0;
        foreach ($entries as $number => $entryId) {
            $n += DB::table('inventory_purchase_invoices')->where('invoice_number', $number)->whereNull('journal_entry_id')->update(['journal_entry_id' => $entryId]);
        }
        $this->report['invoices_linked_to_entry'] = $n;

        $a = 0;
        foreach (DB::table('accounting_fixed_assets')->whereNull('acquisition_journal_entry_id')->where('notes', 'like', '%Purchase Invoice: %')->get(['id', 'notes']) as $asset) {
            if (preg_match('/Purchase Invoice: (\S+)/', $asset->notes, $m) && isset($entries[$m[1]])) {
                $a += DB::table('accounting_fixed_assets')->where('id', $asset->id)->update(['acquisition_journal_entry_id' => $entries[$m[1]]]);
            }
        }
        $this->report['assets_linked_to_entry'] = $a;
    }

    /** item_stock was built only from purchase lines, so it is rebuilt from them with the right warehouses. */
    private function rebuildStock(): void
    {
        $this->report['stock_total_before'] = round((float) DB::table('item_stock')->sum('quantity'), 3);
        $want = DB::table('inventory_purchase_invoice_items as l')
            ->join('inventory_purchase_invoices as i', 'i.id', 'l.purchase_invoice_id')
            ->whereNull('i.deleted_at')->whereNotNull('l.item_id')->whereNotNull('l.warehouse_id')->where('l.quantity', '>', 0)
            ->groupBy('l.item_id', 'l.warehouse_id')->selectRaw('l.item_id, l.warehouse_id, sum(l.quantity) q')->get();
        // Every item that any purchase line (also of removed drafts) ever put in stock.
        $itemIds = DB::table('inventory_purchase_invoice_items')->whereNotNull('item_id')->distinct()->pluck('item_id')->all();

        DB::table('item_stock')->whereIn('item_id', $itemIds)->update(['quantity' => 0, 'updated_at' => now()]);
        foreach ($want as $w) {
            DB::table('item_stock')->updateOrInsert(
                ['item_id' => $w->item_id, 'warehouse_id' => $w->warehouse_id],
                ['quantity' => round((float) $w->q, 4), 'updated_at' => now()]
            );
        }
        DB::table('item_stock')->whereNull('created_at')->update(['created_at' => now()]);
        $this->report['stock_total_after'] = round((float) DB::table('item_stock')->sum('quantity'), 3);
    }
}
