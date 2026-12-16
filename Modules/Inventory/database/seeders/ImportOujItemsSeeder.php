<?php

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\Entity;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * يستورد الأصناف (1,058 صنف) والتصنيفات (21) والوحدات (3) والمخازن الافتراضية (3)
 * من ملف النظام القديم (My Word / Ouj International):
 *   file/بيانات My Word - الحسابات والأصناف والأصول.xlsx  (شيت: الأصناف)
 *
 * آمن لإعادة التشغيل (Idempotent) بالكامل داخل Transaction واحدة.
 *
 * التشغيل:
 *   php artisan db:seed --class="Modules\Inventory\Database\Seeders\ImportOujItemsSeeder"
 */
class ImportOujItemsSeeder extends Seeder
{
    private const EXCEL_PATH = 'file/بيانات My Word - الحسابات والأصناف والأصول.xlsx';
    private const SHEET_NAME = 'الأصناف';
    private const ENTITY_CODE = 'ENT-0001';

    /** @var array<string, array{ar: string, en: string}> */
    private const UNIT_LABELS = [
        'PCS'  => ['ar' => 'قطعة', 'en' => 'Piece'],
        'Nos'  => ['ar' => 'عدد', 'en' => 'Number'],
        'Unit' => ['ar' => 'وحدة', 'en' => 'Unit'],
    ];

    /** @var array<string, array{ar: string, en: string}> */
    private const CATEGORY_FALLBACK_TRANSLATIONS = [
        'Activity'          => ['ar' => 'الأنشطة', 'en' => 'Activity'],
        'Camps'             => ['ar' => 'المخيمات والنوادي', 'en' => 'Camps'],
        'Extratime'         => ['ar' => 'وقت إضافي', 'en' => 'Extratime'],
        'Fee Component'     => ['ar' => 'مكونات الرسوم', 'en' => 'Fee Component'],
        'Fixed Asset'       => ['ar' => 'أصول ثابتة', 'en' => 'Fixed Asset'],
        'Graduation'        => ['ar' => 'حفلات التخرج', 'en' => 'Graduation'],
        'Purchase Invoices' => ['ar' => 'فواتير المشتريات', 'en' => 'Purchase Invoices'],
        'Stationary'        => ['ar' => 'قرطاسية وأدوات مكتبية', 'en' => 'Stationary'],
        'Summer Camp'       => ['ar' => 'النادي الصيفي', 'en' => 'Summer Camp'],
        'Toys'              => ['ar' => 'ألعاب', 'en' => 'Toys'],
        'Uniform'           => ['ar' => 'الزي الرسمي', 'en' => 'Uniform'],
    ];

    /** @var array<string, array{code: string, type: string, ar: string, en: string}> */
    private const WAREHOUSE_DEFINITIONS = [
        'المخزن الرئيسي للمشتريات - Main Inventory for Purchases WH - MW' => [
            'code' => 'WH-OUJ-PUR',
            'type' => 'central',
            'ar'   => 'المخزن الرئيسي للمشتريات',
            'en'   => 'Main Inventory for Purchases WH',
        ],
        'المخزن الرئيسي للملابس - Main Inventory for Uniform WH - MW' => [
            'code' => 'WH-OUJ-UNI',
            'type' => 'central',
            'ar'   => 'المخزن الرئيسي للملابس',
            'en'   => 'Main Inventory for Uniform WH',
        ],
        'Stores - MW' => [
            'code' => 'WH-OUJ-STR',
            'type' => 'central',
            'ar'   => 'المخازن العامة',
            'en'   => 'General Stores',
        ],
    ];

    public function run(): void
    {
        $fullPath = base_path(self::EXCEL_PATH);
        if (! is_file($fullPath)) {
            throw new RuntimeException("Excel file not found: {$fullPath}");
        }

        // Ensure Inventory permissions exist and are assigned to Admin / Super Admin
        $this->call(InventoryPermissionSeeder::class);

        $this->command?->info('Reading Excel sheet: ' . self::SHEET_NAME);
        $spreadsheet = IOFactory::load($fullPath);
        $sheet = $spreadsheet->getSheetByName(self::SHEET_NAME);

        if (! $sheet) {
            throw new RuntimeException("Sheet '" . self::SHEET_NAME . "' not found in {$fullPath}");
        }

        $highestRow = $sheet->getHighestRow();
        $rows = [];
        for ($r = 2; $r <= $highestRow; $r++) {
            $row = $sheet->rangeToArray("A{$r}:R{$r}", null, true, false)[0];
            $code = trim((string) ($row[0] ?? ''));
            $name = trim((string) ($row[1] ?? ''));
            if ($code === '' && $name === '') {
                continue;
            }
            $rows[] = [
                'code'            => $code,
                'name'            => $name !== '' ? $name : $code,
                'category'        => trim((string) ($row[2] ?? 'General')) ?: 'General',
                'unit'            => trim((string) ($row[3] ?? 'PCS')) ?: 'PCS',
                'is_stock'        => trim((string) ($row[4] ?? '')) === 'نعم',
                'is_sales'        => trim((string) ($row[5] ?? '')) === 'نعم',
                'is_purchase'     => trim((string) ($row[6] ?? '')) === 'نعم',
                'is_fixed_asset'  => trim((string) ($row[7] ?? '')) === 'نعم',
                'asset_category'  => trim((string) ($row[8] ?? '')),
                'is_disabled'     => trim((string) ($row[9] ?? '')) === 'نعم',
                'warehouse'       => trim((string) ($row[12] ?? '')),
                'income_account'  => trim((string) ($row[13] ?? '')),
                'expense_account' => trim((string) ($row[14] ?? '')),
                'selling_price'   => is_numeric($row[17] ?? null) ? (float) $row[17] : 0.0,
            ];
        }

        $this->command?->info('Parsed ' . count($rows) . ' item rows. Importing inside a single transaction...');

        DB::transaction(function () use ($rows) {
            $now = now();

            // 1. Resolve Entity for warehouses
            $entityId = Entity::query()->where('code', self::ENTITY_CODE)->value('id')
                ?? Entity::query()->orderBy('id')->value('id');

            if (! $entityId) {
                throw new RuntimeException('No Accounting Entity found in `entities` table to attach warehouses.');
            }

            // 2. Upsert Units
            $unitMap = [];
            $distinctUnits = array_values(array_unique(array_column($rows, 'unit')));
            foreach ($distinctUnits as $symbol) {
                $unitId = DB::table('units')->where('symbol', $symbol)->value('id');
                if (! $unitId) {
                    $unitId = DB::table('units')->insertGetId([
                        'symbol'     => $symbol,
                        'status'     => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $labels = self::UNIT_LABELS[$symbol] ?? ['ar' => $symbol, 'en' => $symbol];
                foreach (['ar', 'en'] as $locale) {
                    DB::table('unit_translations')->updateOrInsert(
                        ['unit_id' => $unitId, 'locale' => $locale],
                        ['name' => $labels[$locale]]
                    );
                }

                $unitMap[$symbol] = (int) $unitId;
            }

            // 3. Upsert Categories
            $categoryMap = [];
            $distinctCategories = array_values(array_unique(array_column($rows, 'category')));
            sort($distinctCategories);
            $sortOrder = 1;
            foreach ($distinctCategories as $rawCategory) {
                $catCode = 'CAT-OUJ-' . str_pad((string) $sortOrder, 3, '0', STR_PAD_LEFT);
                [$enName, $arName] = $this->splitBilingualLabel($rawCategory);

                $catId = DB::table('item_categories')->where('code', $catCode)->value('id');
                if (! $catId) {
                    // Also check if already exists by translation name
                    $catId = DB::table('item_category_translations')
                        ->where('locale', 'en')
                        ->where('name', $enName)
                        ->value('item_category_id');
                }
                if (! $catId) {
                    $catId = DB::table('item_categories')->insertGetId([
                        'parent_id'  => null,
                        'code'       => $catCode,
                        'sort_order' => $sortOrder,
                        'status'     => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                DB::table('item_category_translations')->updateOrInsert(
                    ['item_category_id' => $catId, 'locale' => 'ar'],
                    ['name' => $arName, 'description' => null]
                );
                DB::table('item_category_translations')->updateOrInsert(
                    ['item_category_id' => $catId, 'locale' => 'en'],
                    ['name' => $enName, 'description' => null]
                );

                $categoryMap[$rawCategory] = (int) $catId;
                $sortOrder++;
            }

            // 4. Upsert Warehouses
            $warehouseMap = [];
            $distinctWarehouses = array_values(array_unique(array_filter(array_column($rows, 'warehouse'))));
            $whIdx = 1;
            foreach ($distinctWarehouses as $rawWarehouse) {
                $def = self::WAREHOUSE_DEFINITIONS[$rawWarehouse] ?? [
                    'code' => 'WH-OUJ-' . str_pad((string) $whIdx, 3, '0', STR_PAD_LEFT),
                    'type' => 'central',
                    'ar'   => $rawWarehouse,
                    'en'   => $rawWarehouse,
                ];

                $whId = DB::table('warehouses')->where('code', $def['code'])->value('id');
                if (! $whId) {
                    $whId = DB::table('warehouses')->insertGetId([
                        'entity_id'  => $entityId,
                        'branch_id'  => null,
                        'code'       => $def['code'],
                        'type'       => $def['type'],
                        'status'     => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                DB::table('warehouse_translations')->updateOrInsert(
                    ['warehouse_id' => $whId, 'locale' => 'ar'],
                    ['name' => $def['ar'], 'description' => $rawWarehouse]
                );
                DB::table('warehouse_translations')->updateOrInsert(
                    ['warehouse_id' => $whId, 'locale' => 'en'],
                    ['name' => $def['en'], 'description' => $rawWarehouse]
                );

                $warehouseMap[$rawWarehouse] = (int) $whId;
                $whIdx++;
            }

            // 5. Upsert Items, Translations & Default Warehouse Stock Links
            $inserted = 0;
            $updated = 0;
            $stockLinked = 0;

            foreach ($rows as $r) {
                $status = $r['is_disabled'] ? 'inactive' : 'active';
                $categoryId = $categoryMap[$r['category']];
                $unitId = $unitMap[$r['unit']] ?? null;

                $existingItemId = DB::table('items')->where('code', $r['code'])->value('id');
                if ($existingItemId) {
                    DB::table('items')->where('id', $existingItemId)->update([
                        'category_id'   => $categoryId,
                        'unit_id'       => $unitId,
                        'selling_price' => $r['selling_price'],
                        'status'        => $status,
                        'deleted_at'    => null,
                        'updated_at'    => $now,
                    ]);
                    $itemId = (int) $existingItemId;
                    $updated++;
                } else {
                    $itemId = (int) DB::table('items')->insertGetId([
                        'category_id'   => $categoryId,
                        'unit_id'       => $unitId,
                        'code'          => $r['code'],
                        'barcode'       => null,
                        'image_path'    => null,
                        'cost_price'    => 0,
                        'selling_price' => $r['selling_price'],
                        'status'        => $status,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ]);
                    $inserted++;
                }

                $descParts = [];
                if ($r['expense_account'] !== '') {
                    $descParts[] = 'Expense Account: ' . $r['expense_account'];
                }
                if ($r['income_account'] !== '') {
                    $descParts[] = 'Income Account: ' . $r['income_account'];
                }
                if ($r['is_fixed_asset'] && $r['asset_category'] !== '') {
                    $descParts[] = 'Asset Category: ' . $r['asset_category'];
                }
                $description = $descParts !== [] ? implode(' | ', $descParts) : null;

                foreach (['ar', 'en'] as $locale) {
                    DB::table('item_translations')->updateOrInsert(
                        ['item_id' => $itemId, 'locale' => $locale],
                        ['name' => $r['name'], 'description' => $description]
                    );
                }

                if ($r['warehouse'] !== '' && isset($warehouseMap[$r['warehouse']])) {
                    $whId = $warehouseMap[$r['warehouse']];
                    $existsStock = DB::table('item_stock')
                        ->where('item_id', $itemId)
                        ->where('warehouse_id', $whId)
                        ->exists();
                    if (! $existsStock) {
                        DB::table('item_stock')->insert([
                            'item_id'      => $itemId,
                            'warehouse_id' => $whId,
                            'quantity'     => 0,
                            'created_at'   => $now,
                            'updated_at'   => $now,
                        ]);
                        $stockLinked++;
                    }
                }
            }

            $this->command?->info("Units synced: " . count($unitMap));
            $this->command?->info("Categories synced: " . count($categoryMap));
            $this->command?->info("Warehouses synced: " . count($warehouseMap));
            $this->command?->info("Items inserted: {$inserted}, updated: {$updated}, warehouse links created: {$stockLinked}");
        });
    }

    /**
     * Split bilingual category names like "Kitchen supplies - مستلزمات المطبخ" into [en, ar].
     *
     * @return array{0: string, 1: string}
     */
    private function splitBilingualLabel(string $raw): array
    {
        if (isset(self::CATEGORY_FALLBACK_TRANSLATIONS[$raw])) {
            $t = self::CATEGORY_FALLBACK_TRANSLATIONS[$raw];
            return [$t['en'], $t['ar']];
        }

        if (str_contains($raw, ' - ')) {
            [$left, $right] = explode(' - ', $raw, 2);
            $left = trim($left);
            $right = trim($right);
            $leftIsArabic = (bool) preg_match('/\p{Arabic}/u', $left);
            $rightIsArabic = (bool) preg_match('/\p{Arabic}/u', $right);

            if ($leftIsArabic && ! $rightIsArabic) {
                return [$right, $left];
            }
            if (! $leftIsArabic && $rightIsArabic) {
                return [$left, $right];
            }
        }

        return [$raw, $raw];
    }
}
