<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * يربط بنود فواتير المشتريات (inventory_purchase_invoice_items) بأصناف المخزون (items)
 * ويحدّث سعر التكلفة (items.cost_price) بآخر سعر شراء موجب من الفواتير،
 * بدون أي تأثير على القيود أو ميزان المراجعة أو الأصول أو إجماليات الفواتير.
 *
 * التشغيل:
 *   php artisan db:seed --class="Modules\Accounting\Database\Seeders\SyncPurchaseItemsToInventorySeeder"
 */
class SyncPurchaseItemsToInventorySeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('inventory_purchase_invoice_items') || ! Schema::hasTable('items')) {
            $this->command?->warn('Required tables not found.');
            return;
        }

        // Build lookup map from items (code, barcode) and item_translations (name)
        $itemLookup = [];
        foreach (DB::table('items')->whereNull('deleted_at')->get(['id', 'code', 'barcode']) as $item) {
            foreach ([$item->code, $item->barcode] as $key) {
                $nk = $this->normalize((string) $key);
                if ($nk !== '' && ! isset($itemLookup[$nk])) {
                    $itemLookup[$nk] = (int) $item->id;
                }
            }
        }
        if (Schema::hasTable('item_translations')) {
            foreach (DB::table('item_translations')->get(['item_id', 'name']) as $tr) {
                $nk = $this->normalize((string) $tr->name);
                if ($nk !== '' && ! isset($itemLookup[$nk])) {
                    $itemLookup[$nk] = (int) $tr->item_id;
                }
            }
        }

        $rows = DB::table('inventory_purchase_invoice_items as pii')
            ->join('inventory_purchase_invoices as pi', 'pi.id', '=', 'pii.purchase_invoice_id')
            ->whereNull('pi.deleted_at')
            ->orderBy('pi.invoice_date', 'asc')
            ->orderBy('pii.id', 'asc')
            ->get([
                'pii.id',
                'pii.item_id',
                'pii.description',
                'pii.unit_price',
            ]);

        $linked = 0;
        $alreadyLinked = 0;
        $unmatched = 0;
        $latestCostByItem = [];

        DB::transaction(function () use ($rows, $itemLookup, &$linked, &$alreadyLinked, &$unmatched, &$latestCostByItem) {
            foreach ($rows as $row) {
                $itemId = $row->item_id ? (int) $row->item_id : null;

                if ($itemId) {
                    $alreadyLinked++;
                } else {
                    $key = $this->normalize((string) $row->description);
                    $itemId = $key !== '' ? ($itemLookup[$key] ?? null) : null;
                    if ($itemId) {
                        DB::table('inventory_purchase_invoice_items')
                            ->where('id', $row->id)
                            ->update(['item_id' => $itemId]);
                        $linked++;
                    } else {
                        $unmatched++;
                    }
                }

                if ($itemId && (float) $row->unit_price > 0) {
                    $latestCostByItem[$itemId] = round((float) $row->unit_price, 4);
                }
            }

            foreach ($latestCostByItem as $itemId => $cost) {
                DB::table('items')
                    ->where('id', $itemId)
                    ->update(['cost_price' => $cost]);
            }
        });

        $this->command?->info("Purchase items sync complete:");
        $this->command?->line(" - Newly linked items: {$linked}");
        $this->command?->line(" - Already linked: {$alreadyLinked}");
        $this->command?->line(" - Unmatched descriptions: {$unmatched}");
        $this->command?->line(" - Items cost_price updated: " . count($latestCostByItem));
    }

    private function normalize(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    }
}
