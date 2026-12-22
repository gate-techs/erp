<?php

namespace Modules\Accounting\Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Accounting\Enums\CostCenterStatus;
use Modules\Accounting\Enums\CostCenterType;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Models\Journal;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * يستورد أحدث بيانات المحاسبة من مجلد file/ على الكيان الحالي (ENT-0001):
 *   1. القيود المحاسبية (GL Full Export - Journal Format (1).xlsx) + مطابقة كاملة مع Trial Balance Plus (1).xlsx
 *   2. الموردين (الموردين)
 *   3. فواتير المشتريات وأصنافها (فواتير المشتريات + أصناف المشتريات)
 *   4. الأصول الثابتة وجدول الإهلاك (الأصول + جدول الإهلاك) مع ربط قيود الإهلاك
 *
 * يُبقي كما هو بدون حذف:
 *   - الكيان (entities)
 *   - شجرة الحسابات (accounts, account_translations)
 *   - الإعدادات والقواعد (accounting_posting_rules, deferred_revenue_rules, recurring_entries,
 *     fiscal_years, accounting_lock_dates, accounting_cost_centers, journals, cash_accounts)
 *
 * ويفرّغ فقط:
 *   - القيود وحركاتها والتسويات البنكية والمطابقات
 *   - الموردين وفواتير المشتريات وأصنافها ومدفوعاتها
 *   - الأصول الثابتة وجدول الإهلاك
 *
 * الدفاتر: كل قيد يدخل دفتره حسب حركة النقدية (حسابات 1111 ما عدا خطابات/ودائع الضمان):
 *   - النقدية مدينة فقط  => سندات القبض (RCV)
 *   - النقدية دائنة فقط  => سندات الصرف (DSB)
 *   - غير ذلك           => قيود اليومية العامة (GJ)
 * وبعد الاستيراد يتم ضبط المخازن والأرصدة (FixOujPurchasesFromWorkbookSeeder) في نفس المعاملة.
 *
 * تجربة بدون حفظ (الافتراضي):
 *   php artisan db:seed --class="Modules\Accounting\Database\Seeders\ImportOujLatestAccountingSeeder" --force
 * التنفيذ الفعلي:
 *   OUJ_IMPORT_COMMIT=1 php artisan db:seed --class="Modules\Accounting\Database\Seeders\ImportOujLatestAccountingSeeder" --force
 */
class ImportOujLatestAccountingSeeder extends Seeder
{
    private const ENTITY_CODE = 'ENT-0001';

    private const FILE_GL   = 'file/GL Full Export - Journal Format (1).xlsx';
    private const FILE_TB   = 'file/Trial Balance Plus (1).xlsx';
    private const FILE_DATA_CANDIDATES = [
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم (1).xlsx',
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم.xlsx',
    ];

    /** Voucher journals: code => [ar name, en name, ar description]. */
    private const VOUCHER_JOURNALS = [
        'RCV' => ['سندات القبض', 'Receipt Vouchers', 'قيود تحصيل النقدية في الصندوق والبنوك والمنصات.'],
        'DSB' => ['سندات الصرف', 'Payment Vouchers', 'قيود صرف النقدية من الصندوق والبنوك والعهد.'],
    ];

    /** Cash-like account prefix, and codes under it that are not cash (guarantees). */
    private const CASH_PREFIX = '1111';
    private const NON_CASH_PREFIXES = ['111113'];

    protected string $fileData = '';

    /** @var array<string, int> journal code => id */
    protected array $journalIds = [];

    /** @var array<int, true> account id => is cash */
    protected array $cashAccountIds = [];

    /** فرع (من الملف) => [كود, اسم عربي, اسم إنجليزي] */
    private const COST_CENTERS = [
        'Abu Fteira' => ['ABU-FTR', 'أبو فطيرة', 'Abu Fteira'],
        'Zahra'      => ['ZAHRA',   'الزهراء',   'Zahra'],
        'Main - MW'  => ['MAIN-MW', 'الإدارة الرئيسية - ماي وورد', 'Main - MW'],
        'General'    => ['GENERAL', 'عام',       'General'],
        'HQ'         => ['HQ',      'المقر الرئيسي', 'Head Quarters'],
        'Qusour'     => ['QUSOUR',  'القصور',    'Qusour'],
    ];

    /** فئة الأصل => [حساب الأصل, حساب الإهلاك المتراكم, حساب مصروف الإهلاك] */
    private const ASSET_CATEGORY_ACCOUNTS = [
        'Nursery License - رخص الحضانات'                                  => ['1211151001', '1211151002', '5311191001'],
        'System License - رخص النظام'                                     => ['1211141001', '1211141002', '5311181001'],
        'Building Improvements - تحسينات على العين الماجرة'               => ['1311131001', '1311131002', '5311131001'],
        'Furniture & Fixtures - الأثاث والتجهيزات'                        => ['1311141001', '1311141002', '5311141001'],
        "Computer & Office Equipment's - كمبيوترات - طابعات - مكائن تصوير" => ['1311151001', '1311151002', '5311151001'],
        'العاب داخلية وخارجية'                                            => ['1311161001', '1311161002', '5311161001'],
        'اجهزة الكترونية -و معدات'                                        => ['1311211001', '1311211002', '5311221001'],
    ];

    protected int $entityId;
    protected ?int $userId = null;
    protected int $fiscalYearId;
    protected int $generalJournalId;

    /** @var array<string, int> account code => id */
    protected array $accountIds = [];

    /** @var array<string, int> branch/cost-center label => id */
    protected array $costCenterIds = [];

    /** @var array<string, int> source entry_no => journal_entries.id */
    protected array $entryIdByNo = [];

    /** @var array<string, int> normalized supplier key => inventory_suppliers.id */
    protected array $supplierIdMap = [];

    /** @var array<string, int> used supplier codes */
    protected array $usedSupplierCodes = [];

    public function run(): void
    {
        $this->fileData = collect(self::FILE_DATA_CANDIDATES)->first(fn ($f) => is_file(base_path($f))) ?? self::FILE_DATA_CANDIDATES[0];
        $this->checkFilesExist();

        $entity = Entity::where('code', self::ENTITY_CODE)->first()
            ?? Entity::first()
            ?? throw new RuntimeException('No accounting entity found. Please keep entities table seeded.');
        $this->entityId = (int) $entity->id;

        $this->userId = User::query()->orderBy('id')->value('id');

        $this->loadExistingSetup();

        $this->command?->info('Reading Excel files...');
        $glRows       = $this->readGlRows(base_path(self::FILE_GL));
        $tbData       = $this->readTrialBalance(base_path(self::FILE_TB));
        $sheets       = $this->readDataWorkbookSheets(base_path($this->fileData));

        $this->command?->line(' - GL lines read: ' . count($glRows));
        $this->command?->line(' - TB ledger accounts read: ' . count($tbData['ledgers']));
        $this->command?->line(' - Suppliers read: ' . count($sheets['الموردين']));
        $this->command?->line(' - Purchase invoices read: ' . count($sheets['فواتير المشتريات']));
        $this->command?->line(' - Purchase items read: ' . count($sheets['أصناف المشتريات']));
        $this->command?->line(' - Fixed assets read: ' . count($sheets['الأصول']));
        $this->command?->line(' - Depreciation rows read: ' . count($sheets['جدول الإهلاك']));

        $db = DB::getDatabaseName();
        $commit = true;
        if ($this->command) {
            $this->command->warn("Database: [{$db}] | Entity: [{$entity->code}] (ID {$this->entityId})");
            $this->command->warn('Will CLEAR: journal entries, bank reconciliations, matchings, suppliers, purchases, fixed assets & depreciations.');
            $this->command->info('Will KEEP: entities, Chart of Accounts, settings, posting rules, fiscal years, journals, cost centers, cash accounts.');
            $this->reportEntriesNotInFile($glRows);
            $commit = filter_var(getenv('OUJ_IMPORT_COMMIT') ?: false, FILTER_VALIDATE_BOOL);
            $this->command->warn($commit ? 'MODE: COMMIT (changes will be saved)' : 'MODE: DRY RUN (everything will be rolled back). Set OUJ_IMPORT_COMMIT=1 to save.');
        }

        // Disable FK checks during delete-based clearing inside transaction (keeps rollback safe)
        Schema::disableForeignKeyConstraints();
        DB::beginTransaction();

        try {
            $this->clearTransactionalTables();
            $this->ensureMissingCostCenters();
            $this->ensureVoucherJournals();

            $glStats = $this->importEntries($glRows);
            $this->verifyTrialBalance($tbData, $glStats);
            $this->recalculateCashAccountBalances();

            $supCount = $this->importSuppliers($sheets['الموردين']);
            $piStats  = $this->importPurchases($sheets['فواتير المشتريات'], $sheets['أصناف المشتريات']);
            $faStats  = $this->importFixedAssets($sheets['الأصول'], $sheets['جدول الإهلاك']);

            // Warehouses, item links, entry links and stock, from the same workbook.
            $fix = new \Modules\Inventory\Database\Seeders\FixOujPurchasesFromWorkbookSeeder();
            $fix->apply(false);

            $this->command?->info('Summary:');
            $this->command?->line(" - Journal Entries: {$glStats['entries']} (from {$glStats['source_entries']} source, {$glStats['split']} split by date) | Lines: {$glStats['lines']}");
            $this->command?->line(" - GL Totals: Debit " . number_format($glStats['debit'], 3) . ' / Credit ' . number_format($glStats['credit'], 3));
            $this->command?->line(" - Suppliers: {$supCount}");
            $this->command?->line(" - Purchase Invoices: {$piStats['invoices']} (skipped cancelled: {$piStats['skipped_cancelled']}) | Items: {$piStats['items']}");
            $this->command?->line(" - Fixed Assets: {$faStats['assets']} | Depreciation rows: {$faStats['depreciations']} (linked to GL: {$faStats['linked_je']})");
            foreach (DB::table('journal_entries as e')->join('journals as j', 'j.id', '=', 'e.journal_id')->where('e.entity_id', $this->entityId)->groupBy('j.code')->selectRaw('j.code, count(*) n')->pluck('n', 'code') as $code => $n) {
                $this->command?->line(" - Journal {$code}: {$n} entries");
            }
            foreach ($fix->report as $k => $v) {
                $this->command?->line(" - Inventory {$k}: {$v}");
            }

            if ($commit) {
                DB::commit();
                $this->command?->info('DONE! All data committed successfully.');
            } else {
                DB::rollBack();
                $this->command?->warn('DRY RUN complete — transaction rolled back. Nothing was changed.');
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    // ------------------------------------------------------------------ setup & clearing

    protected function checkFilesExist(): void
    {
        foreach ([self::FILE_GL, self::FILE_TB, $this->fileData] as $rel) {
            if (! is_file(base_path($rel))) {
                throw new RuntimeException("Required Excel file not found: {$rel}");
            }
        }
    }

    protected function loadExistingSetup(): void
    {
        $this->accountIds = DB::table('accounts')
            ->where('entity_id', $this->entityId)
            ->pluck('id', 'code')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($this->accountIds)) {
            throw new RuntimeException("Chart of Accounts is empty for entity {$this->entityId}. Please keep accounts seeded.");
        }

        $fy = FiscalYear::where('entity_id', $this->entityId)
            ->orderByDesc('start_date')
            ->first();
        if (! $fy) {
            throw new RuntimeException("No Fiscal Year found for entity {$this->entityId}.");
        }
        $this->fiscalYearId = (int) $fy->id;

        $gj = Journal::where('entity_id', $this->entityId)->where('code', 'GJ')->first()
            ?? Journal::where('entity_id', $this->entityId)->where('type', 'general')->first()
            ?? Journal::where('entity_id', $this->entityId)->first();
        if (! $gj) {
            throw new RuntimeException("No General Journal found for entity {$this->entityId}.");
        }
        $this->generalJournalId = (int) $gj->id;

        $existingCCs = CostCenter::where('entity_id', $this->entityId)->get();
        $byCode = $existingCCs->keyBy('code');
        foreach (self::COST_CENTERS as $label => [$code]) {
            if (isset($byCode[$code])) {
                $this->costCenterIds[$label] = (int) $byCode[$code]->id;
                $this->costCenterIds[$code]  = (int) $byCode[$code]->id;
            }
        }
    }

    protected function ensureMissingCostCenters(): void
    {
        foreach (self::COST_CENTERS as $label => [$code, $ar, $en]) {
            if (isset($this->costCenterIds[$label])) {
                continue;
            }
            $cc = CostCenter::create([
                'entity_id'  => $this->entityId,
                'code'       => $code,
                'type'       => CostCenterType::COST,
                'status'     => CostCenterStatus::ACTIVE,
                'created_by' => $this->userId,
            ]);
            $cc->translateOrNew('ar')->name = $ar;
            $cc->translateOrNew('en')->name = $en;
            $cc->save();
            $this->costCenterIds[$label] = (int) $cc->id;
            $this->costCenterIds[$code]  = (int) $cc->id;
        }
    }

    protected function clearTransactionalTables(): void
    {
        // Note: using DELETE (not TRUNCATE) so everything remains inside the DB transaction for dry-run rollback!
        $tables = [
            'accounting_fixed_asset_depreciations',
            'accounting_fixed_assets',
            'inventory_purchase_payments',
            'inventory_purchase_invoice_items',
            'inventory_purchase_invoices',
            'inventory_suppliers',
            'accounting_payment_matchings',
            'bank_reconciliation_items',
            'bank_reconciliations',
            'journal_entry_lines',
            'journal_entries',
        ];

        $this->command?->info('Clearing transactional tables (keeping accounts & settings):');
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $count = DB::table($table)->count();
            DB::table($table)->delete();
            $this->command?->line(" - {$table}: {$count} rows cleared");
        }

        if (Schema::hasTable('hr_payrolls')) {
            $cols = array_values(array_filter(
                ['accrual_journal_entry_id', 'payment_journal_entry_id'],
                fn ($c) => Schema::hasColumn('hr_payrolls', $c)
            ));
            if ($cols) {
                DB::table('hr_payrolls')->update(array_fill_keys($cols, null));
            }
        }
    }

    // ------------------------------------------------------------------ excel readers

    /** @return array<int, array<string, mixed>> */
    protected function readGlRows(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $ss = $reader->load($path);
        $raw = $ss->getActiveSheet()->toArray(null, true, false, false);
        $ss->disconnectWorksheets();
        unset($ss);

        $rows = [];
        foreach (array_slice($raw, 1) as $r) {
            $entryNo = trim((string) ($r[0] ?? ''));
            if ($entryNo === '' || strcasecmp($entryNo, 'Total') === 0 || strcasecmp($entryNo, "'Total'") === 0) {
                continue;
            }

            $accountCode = $this->extractAccountCode((string) ($r[2] ?? ''));
            if ($accountCode === '') {
                continue;
            }

            $rows[] = [
                'entry_no'  => $entryNo,
                'date'      => $this->parseDate($r[1] ?? null),
                'account'   => $accountCode,
                'debit'     => round((float) ($r[4] ?? 0), 4),
                'credit'    => round((float) ($r[5] ?? 0), 4),
                'narration' => trim((string) ($r[7] ?? '')),
                'branch'    => trim((string) ($r[8] ?? '')),
                'party'     => trim((string) ($r[9] ?? '')),
                'reference' => trim((string) ($r[10] ?? '')),
            ];
        }

        return $rows;
    }

    /** @return array{ledgers: array<string, array{debit:float,credit:float}>, total_debit: float, total_credit: float} */
    protected function readTrialBalance(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $ss = $reader->load($path);
        $raw = $ss->getActiveSheet()->toArray(null, true, false, false);
        $ss->disconnectWorksheets();
        unset($ss);

        $ledgers = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach (array_slice($raw, 1) as $r) {
            $accLabel = trim((string) ($r[0] ?? ''));
            $type     = trim((string) ($r[1] ?? ''));

            if (str_contains(strtolower($accLabel), 'total')) {
                $totalDebit  = round((float) ($r[4] ?? 0), 3);
                $totalCredit = round((float) ($r[5] ?? 0), 3);
                continue;
            }

            if (strcasecmp($type, 'Ledger') !== 0) {
                continue;
            }

            $code = $this->extractAccountCode($accLabel);
            if ($code === '') {
                continue;
            }

            $ledgers[$code] = [
                'debit'  => round((float) ($r[4] ?? 0), 3),
                'credit' => round((float) ($r[5] ?? 0), 3),
            ];
        }

        return [
            'ledgers'      => $ledgers,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /** @return array<string, array<int, array<int, mixed>>> */
    protected function readDataWorkbookSheets(string $path): array
    {
        $wanted = ['الموردين', 'فواتير المشتريات', 'أصناف المشتريات', 'الأصول', 'جدول الإهلاك'];
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly($wanted);
        $ss = $reader->load($path);

        $out = [];
        foreach ($wanted as $name) {
            $sheet = $ss->getSheetByName($name);
            if (! $sheet) {
                throw new RuntimeException("Sheet [{$name}] not found in " . $this->fileData);
            }
            $rows = $sheet->toArray(null, true, false, false);
            $out[$name] = array_slice($rows, 1);
        }

        $ss->disconnectWorksheets();
        unset($ss);

        return $out;
    }

    // ------------------------------------------------------------------ step 1: journal entries

    /** @return array{source_entries:int,entries:int,lines:int,split:int,debit:float,credit:float} */
    protected function importEntries(array $glRows): array
    {
        $groups = [];
        foreach ($glRows as $l) {
            $groups[$l['entry_no']][$l['date']][] = $l;
        }

        $now = now();
        $entryCount = 0;
        $lineCount = 0;
        $split = 0;
        $sumD = 0.0;
        $sumC = 0.0;
        $lineBuffer = [];

        foreach ($groups as $entryNo => $byDate) {
            ksort($byDate);
            $multi = count($byDate) > 1;
            if ($multi) {
                $split++;
            }
            $idx = 0;

            foreach ($byDate as $date => $lines) {
                $idx++;
                $number = $multi ? "{$entryNo}/{$idx}" : $entryNo;

                $td = round(array_sum(array_column($lines, 'debit')), 4);
                $tc = round(array_sum(array_column($lines, 'credit')), 4);
                if (abs($td - $tc) > 0.005) {
                    throw new RuntimeException("Entry {$number} is not balanced ({$td} vs {$tc})");
                }

                $narration = '';
                $reference = null;
                foreach ($lines as $l) {
                    $narration = $narration !== '' ? $narration : $l['narration'];
                    $reference = $reference ?? ($l['reference'] !== '' ? mb_substr($l['reference'], 0, 100) : null);
                }

                $entryId = (int) DB::table('journal_entries')->insertGetId([
                    'entity_id'       => $this->entityId,
                    'fiscal_year_id'  => $this->fiscalYearId,
                    'journal_id'      => $this->journalFor($lines),
                    'entry_number'    => $number,
                    'entry_date'      => $date,
                    'accounting_date' => $date,
                    'reference'       => $reference,
                    'entry_type'      => 'manual',
                    'currency'        => 'KWD',
                    'exchange_rate'   => 1,
                    'status'          => 'posted',
                    'total_debit'     => $td,
                    'total_credit'    => $tc,
                    'is_balanced'     => true,
                    'narration'       => $narration !== '' ? $narration : $entryNo,
                    'posted_at'       => $now,
                    'posted_by'       => $this->userId,
                    'is_reversal'     => false,
                    'created_by'      => $this->userId,
                    'updated_by'      => $this->userId,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
                $entryCount++;

                if (! isset($this->entryIdByNo[$entryNo])) {
                    $this->entryIdByNo[$entryNo] = $entryId;
                }
                $this->entryIdByNo[$number] = $entryId;

                foreach ($lines as $order => $l) {
                    if (! isset($this->accountIds[$l['account']])) {
                        throw new RuntimeException("Entry {$entryNo}: account code [{$l['account']}] not found in Chart of Accounts");
                    }
                    $lineBuffer[] = [
                        'journal_entry_id' => $entryId,
                        'account_id'       => $this->accountIds[$l['account']],
                        'cost_center_id'   => $this->costCenterIds[$l['branch']] ?? null,
                        'partner_name'     => $l['party'] !== '' ? mb_substr($l['party'], 0, 255) : null,
                        'description'      => $l['narration'] !== '' ? mb_substr($l['narration'], 0, 500) : null,
                        'debit'            => $l['debit'],
                        'credit'           => $l['credit'],
                        'currency'         => 'KWD',
                        'reconciled'       => false,
                        'line_order'       => $order,
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ];
                    $sumD += $l['debit'];
                    $sumC += $l['credit'];
                    $lineCount++;
                }

                if (count($lineBuffer) >= 1000) {
                    DB::table('journal_entry_lines')->insert($lineBuffer);
                    $lineBuffer = [];
                }
            }
        }

        if ($lineBuffer) {
            DB::table('journal_entry_lines')->insert($lineBuffer);
        }

        return [
            'source_entries' => count($groups),
            'entries'        => $entryCount,
            'lines'          => $lineCount,
            'split'          => $split,
            'debit'          => round($sumD, 3),
            'credit'         => round($sumC, 3),
        ];
    }

    /** Creates the receipt / payment voucher journals if missing, and loads the cash accounts. */
    protected function ensureVoucherJournals(): void
    {
        $this->journalIds['GJ'] = $this->generalJournalId;
        foreach (self::VOUCHER_JOURNALS as $code => [$ar, $en, $desc]) {
            $id = DB::table('journals')->where('entity_id', $this->entityId)->where('code', $code)->whereNull('deleted_at')->value('id');
            if (! $id) {
                $id = DB::table('journals')->insertGetId([
                    'entity_id' => $this->entityId, 'code' => $code, 'type' => 'general', 'currency' => 'KWD',
                    'sequence_prefix' => $code . '/%Y/', 'sequence_number_next' => 1, 'refund_sequence' => 0, 'payment_sequence' => 0,
                    'allow_manual_entries' => 1, 'reconcile' => 0, 'restrict_mode_hash_table' => 0, 'is_active' => 1,
                    'created_by' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach (['ar' => $ar, 'en' => $en] as $locale => $name) {
                    DB::table('journal_translations')->insert(['journal_id' => $id, 'locale' => $locale, 'name' => $name, 'description' => $desc]);
                }
                $this->command?->line(" - Journal {$code} ({$ar}) created");
            }
            $this->journalIds[$code] = (int) $id;
        }

        foreach ($this->accountIds as $code => $id) {
            $code = (string) $code;
            if (str_starts_with($code, self::CASH_PREFIX) && ! collect(self::NON_CASH_PREFIXES)->contains(fn ($p) => str_starts_with($code, $p))) {
                $this->cashAccountIds[$id] = true;
            }
        }
    }

    /** Receipt if cash is only debited, payment if cash is only credited, otherwise general. */
    protected function journalFor(array $lines): int
    {
        $dr = $cr = 0.0;
        foreach ($lines as $l) {
            if (isset($this->cashAccountIds[$this->accountIds[$l['account']] ?? 0])) {
                $dr += $l['debit'];
                $cr += $l['credit'];
            }
        }
        if ($dr > 0.0005 && $cr <= 0.0005) {
            return $this->journalIds['RCV'];
        }
        if ($cr > 0.0005 && $dr <= 0.0005) {
            return $this->journalIds['DSB'];
        }

        return $this->journalIds['GJ'];
    }

    /** Warns about entries that exist in the database but not in the GL file: they will be deleted. */
    protected function reportEntriesNotInFile(array $glRows): void
    {
        $inFile = array_flip(array_unique(array_column($glRows, 'entry_no')));
        $extra = DB::table('journal_entries')->where('entity_id', $this->entityId)->get(['entry_number', 'entry_date', 'narration'])
            ->filter(fn ($e) => ! isset($inFile[preg_replace('~/\d+$~', '', $e->entry_number)]));
        if ($extra->isEmpty()) {
            $this->command->info('All current journal entries come from the GL file.');

            return;
        }
        $this->command->error("{$extra->count()} journal entries are NOT in the GL file and will be DELETED (entered in the new system):");
        foreach ($extra->take(20) as $e) {
            $this->command->line("   {$e->entry_number} | {$e->entry_date} | " . mb_substr((string) $e->narration, 0, 60));
        }
    }

    protected function verifyTrialBalance(array $tbData, array $glStats): void
    {
        $fail = [];
        $check = function (bool $ok, string $label) use (&$fail) {
            $this->command?->line(($ok ? '   [OK]   ' : '   [FAIL] ') . $label);
            if (! $ok) {
                $fail[] = $label;
            }
        };

        $this->command?->info('Verifying GL against Trial Balance Plus (1).xlsx:');

        $tbD = $tbData['total_debit'];
        $tbC = $tbData['total_credit'];
        if ($tbD > 0 || $tbC > 0) {
            $check(
                abs($glStats['debit'] - $tbD) < 0.01 && abs($glStats['credit'] - $tbC) < 0.01,
                "Totals match TB: GL {$glStats['debit']} / {$glStats['credit']} vs TB {$tbD} / {$tbC}"
            );
        }

        $sums = DB::table('journal_entry_lines')
            ->join('accounts', 'accounts.id', '=', 'journal_entry_lines.account_id')
            ->selectRaw('accounts.code, ROUND(SUM(debit),3) as d, ROUND(SUM(credit),3) as c')
            ->groupBy('accounts.code')
            ->get()
            ->keyBy('code');

        $mismatches = [];
        foreach ($tbData['ledgers'] as $code => $tb) {
            $d = (float) ($sums[$code]->d ?? 0);
            $c = (float) ($sums[$code]->c ?? 0);
            if (abs($d - $tb['debit']) > 0.005 || abs($c - $tb['credit']) > 0.005) {
                $mismatches[] = "{$code}: GL {$d}/{$c} vs TB {$tb['debit']}/{$tb['credit']}";
            }
        }
        foreach ($sums as $code => $row) {
            if (! isset($tbData['ledgers'][$code]) && ((float) $row->d !== 0.0 || (float) $row->c !== 0.0)) {
                $mismatches[] = "{$code}: has GL movements ({$row->d}/{$row->c}) but missing from TB";
            }
        }

        $check($mismatches === [], 'Per-account debit/credit match TB (' . count($tbData['ledgers']) . ' ledger accounts)');
        foreach (array_slice($mismatches, 0, 15) as $m) {
            $this->command?->line("          {$m}");
        }

        if ($fail) {
            throw new RuntimeException('Trial Balance verification failed: ' . implode(' | ', $fail));
        }
    }

    protected function recalculateCashAccountBalances(): void
    {
        if (! Schema::hasTable('cash_accounts')) {
            return;
        }
        $cashAccounts = DB::table('cash_accounts')->where('entity_id', $this->entityId)->get();
        foreach ($cashAccounts as $ca) {
            $movement = (float) DB::table('journal_entry_lines')
                ->where('account_id', $ca->account_id)
                ->selectRaw('COALESCE(SUM(debit - credit), 0) as b')
                ->value('b');
            $opening = (float) ($ca->opening_balance ?? 0);
            DB::table('cash_accounts')
                ->where('id', $ca->id)
                ->update(['current_balance' => round($opening + $movement, 4)]);
        }
    }

    // ------------------------------------------------------------------ step 2: suppliers

    protected function importSuppliers(array $rows): int
    {
        if (! Schema::hasTable('inventory_suppliers')) {
            return 0;
        }

        $now = now();
        $count = 0;

        foreach ($rows as $r) {
            $rawCode = trim((string) ($r[0] ?? ''));
            $nameEn  = trim((string) ($r[1] ?? ''));
            $nameAr  = trim((string) ($r[2] ?? ''));
            if ($rawCode === '' && $nameEn === '' && $nameAr === '') {
                continue;
            }

            $displayName = $nameAr !== '' ? $nameAr : ($nameEn !== '' ? $nameEn : $rawCode);
            $code = $this->makeUniqueSupplierCode($rawCode !== '' ? $rawCode : $displayName);

            $id = (int) DB::table('inventory_suppliers')->insertGetId([
                'entity_id'  => $this->entityId,
                'code'       => $code,
                'name'       => mb_substr($displayName, 0, 255),
                'phone'      => $this->nullableTrim($r[4] ?? null, 50),
                'email'      => $this->nullableTrim($r[5] ?? null, 150),
                'tax_number' => $this->nullableTrim($r[6] ?? null, 80),
                'notes'      => trim((string) ($r[3] ?? '')) !== '' ? mb_substr('Group: ' . trim((string) $r[3]), 0, 1000) : null,
                'is_active'  => ((int) ($r[8] ?? 0)) === 0,
                'created_by' => $this->userId,
                'updated_by' => $this->userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ([$rawCode, $nameEn, $nameAr, $code] as $key) {
                $nk = $this->normalizeKey($key);
                if ($nk !== '' && ! isset($this->supplierIdMap[$nk])) {
                    $this->supplierIdMap[$nk] = $id;
                }
            }
            $count++;
        }

        return $count;
    }

    protected function resolveOrCreateSupplier(string $rawCode, string $rawName): int
    {
        foreach ([$rawCode, $rawName] as $k) {
            $nk = $this->normalizeKey($k);
            if ($nk !== '' && isset($this->supplierIdMap[$nk])) {
                return $this->supplierIdMap[$nk];
            }
        }

        $displayName = trim($rawName) !== '' ? trim($rawName) : (trim($rawCode) !== '' ? trim($rawCode) : 'Unknown Supplier');
        $code = $this->makeUniqueSupplierCode(trim($rawCode) !== '' ? trim($rawCode) : $displayName);
        $now = now();

        $id = (int) DB::table('inventory_suppliers')->insertGetId([
            'entity_id'  => $this->entityId,
            'code'       => $code,
            'name'       => mb_substr($displayName, 0, 255),
            'is_active'  => true,
            'notes'      => 'Auto-created from historical purchase invoice',
            'created_by' => $this->userId,
            'updated_by' => $this->userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([$rawCode, $rawName, $code] as $k) {
            $nk = $this->normalizeKey($k);
            if ($nk !== '') {
                $this->supplierIdMap[$nk] = $id;
            }
        }

        return $id;
    }

    protected function makeUniqueSupplierCode(string $raw): string
    {
        $clean = trim($raw);
        if (mb_strlen($clean) > 54) {
            $base = mb_substr($clean, 0, 45) . '-' . substr(md5($clean), 0, 8);
        } else {
            $base = $clean;
        }
        $code = $base !== '' ? $base : 'SUP-' . (count($this->usedSupplierCodes) + 1);
        $lk = mb_strtolower($code);
        $i = 1;
        while (isset($this->usedSupplierCodes[$lk])) {
            $suffix = '-' . (++$i);
            $code = mb_substr($base, 0, 60 - strlen($suffix)) . $suffix;
            $lk = mb_strtolower($code);
        }
        $this->usedSupplierCodes[$lk] = 1;

        return $code;
    }

    // ------------------------------------------------------------------ step 3: purchases

    /** @return array{invoices:int,skipped_cancelled:int,items:int} */
    protected function importPurchases(array $invoiceRows, array $itemRows): array
    {
        if (! Schema::hasTable('inventory_purchase_invoices')) {
            return ['invoices' => 0, 'skipped_cancelled' => 0, 'items' => 0];
        }

        $now = now();
        $invoiceIds = [];
        $skippedCancelled = 0;
        $invCount = 0;

        foreach ($invoiceRows as $r) {
            $invNo = trim((string) ($r[0] ?? ''));
            if ($invNo === '') {
                continue;
            }

            $docStatus = trim((string) ($r[24] ?? ''));
            $statusRaw = trim((string) ($r[19] ?? ''));
            // Only approved invoices: cancelled ones and drafts were never posted in the old system.
            if ($docStatus !== 'معتمد' || strcasecmp($statusRaw, 'Cancelled') === 0) {
                $skippedCancelled++;
                continue;
            }

            $supplierId = $this->resolveOrCreateSupplier(trim((string) ($r[2] ?? '')), trim((string) ($r[3] ?? '')));
            $branch = trim((string) ($r[6] ?? ''));
            $ccLabel = trim((string) ($r[7] ?? ''));
            $costCenterId = $this->costCenterIds[$branch] ?? $this->costCenterIds[$ccLabel] ?? null;

            $invDate = $this->parseDate($r[1] ?? null);
            $dueDate = ! empty($r[8]) ? $this->parseDate($r[8]) : $invDate;

            $subtotal   = round((float) ($r[10] ?? 0), 4);
            $discount   = round((float) ($r[12] ?? 0), 4);
            $total      = round((float) ($r[13] ?? 0), 4);
            $paid       = round((float) ($r[16] ?? 0), 4);
            $remaining  = round((float) ($r[17] ?? 0), 4);

            $payMethod = trim((string) ($r[18] ?? ''));
            $paymentType = strcasecmp($payMethod, 'Cash') === 0 ? 'cash' : 'credit';

            if ($paid >= $total && $total > 0 || strcasecmp($statusRaw, 'Paid') === 0 || ($remaining <= 0.001 && $paid > 0)) {
                $paymentStatus = 'paid';
            } elseif ($paid > 0) {
                $paymentStatus = 'partial';
            } else {
                $paymentStatus = 'unpaid';
            }

            $invoiceId = (int) DB::table('inventory_purchase_invoices')->insertGetId([
                'entity_id'               => $this->entityId,
                'supplier_id'             => $supplierId,
                'cost_center_id'          => $costCenterId,
                'invoice_number'          => mb_substr($invNo, 0, 60),
                'supplier_invoice_number' => $this->nullableTrim($r[4] ?? null, 100),
                'invoice_date'            => $invDate,
                'due_date'                => $dueDate,
                'payment_type'            => $paymentType,
                'subtotal'                => $subtotal,
                'discount_amount'         => $discount,
                'total_amount'            => $total,
                'paid_amount'             => $paid,
                'payment_status'          => $paymentStatus,
                'notes'                   => $this->nullableTrim($r[23] ?? null, 1000),
                'created_by'              => $this->userId,
                'updated_by'              => $this->userId,
                'created_at'              => $now,
                'updated_at'              => $now,
            ]);

            $invoiceIds[$invNo] = $invoiceId;
            $invCount++;
        }

        $itemCount = 0;
        $buffer = [];
        foreach ($itemRows as $r) {
            $invNo = trim((string) ($r[0] ?? ''));
            if (! isset($invoiceIds[$invNo])) {
                continue;
            }

            $expCode = $this->extractAccountCode((string) ($r[17] ?? ''));
            $expAccountId = $expCode !== '' ? ($this->accountIds[$expCode] ?? null) : null;

            $desc = trim((string) ($r[5] ?? ''));
            if ($desc === '') {
                $desc = trim((string) ($r[7] ?? ''));
            }
            if ($desc === '') {
                $desc = trim((string) ($r[4] ?? ''));
            }

            $qty = (float) ($r[8] ?? 1);
            $unitPrice = (float) ($r[14] ?? ($r[10] ?? 0));
            $lineTotal = (float) ($r[15] ?? ($r[11] ?? round($qty * $unitPrice, 4)));

            $buffer[] = [
                'purchase_invoice_id' => $invoiceIds[$invNo],
                'expense_account_id'  => $expAccountId,
                'description'         => $desc !== '' ? mb_substr($desc, 0, 255) : null,
                'quantity'            => round($qty, 4),
                'unit_price'          => round($unitPrice, 4),
                'line_total'          => round($lineTotal, 4),
                'created_at'          => $now,
                'updated_at'          => $now,
            ];
            $itemCount++;

            if (count($buffer) >= 500) {
                DB::table('inventory_purchase_invoice_items')->insert($buffer);
                $buffer = [];
            }
        }
        if ($buffer) {
            DB::table('inventory_purchase_invoice_items')->insert($buffer);
        }

        return [
            'invoices'          => $invCount,
            'skipped_cancelled' => $skippedCancelled,
            'items'             => $itemCount,
        ];
    }

    // ------------------------------------------------------------------ step 4: fixed assets

    /** @return array{assets:int,depreciations:int,linked_je:int} */
    protected function importFixedAssets(array $assetRows, array $depRows): array
    {
        if (! Schema::hasTable('accounting_fixed_assets')) {
            return ['assets' => 0, 'depreciations' => 0, 'linked_je' => 0];
        }

        $now = now();
        $assetIds = [];
        $assetCost = [];
        $assetAccum = [];
        $assetCount = 0;

        foreach ($assetRows as $r) {
            $assetCode = trim((string) ($r[0] ?? ''));
            if ($assetCode === '') {
                continue;
            }

            $category = trim((string) ($r[2] ?? ''));
            $codes = self::ASSET_CATEGORY_ACCOUNTS[$category] ?? null;
            if (! $codes) {
                throw new RuntimeException("Unknown asset category [{$category}] for asset [{$assetCode}]");
            }

            [$accAssetCode, $accAccumCode, $accExpCode] = $codes;
            $assetAccId = $this->accountIds[$accAssetCode] ?? throw new RuntimeException("Account {$accAssetCode} not found");
            $accumAccId = $this->accountIds[$accAccumCode] ?? throw new RuntimeException("Account {$accAccumCode} not found");
            $expAccId   = $this->accountIds[$accExpCode]   ?? throw new RuntimeException("Account {$accExpCode} not found");

            $branch = trim((string) ($r[4] ?? ''));
            $ccLabel = trim((string) ($r[6] ?? ''));
            $costCenterId = $this->costCenterIds[$branch] ?? $this->costCenterIds[$ccLabel] ?? null;

            $purchaseDate = $this->parseDate($r[8] ?? null);
            $depStartDate = ! empty($r[19]) ? $this->parseDate($r[19]) : (! empty($r[9]) ? $this->parseDate($r[9]) : $purchaseDate);

            $totalCost = round((float) ($r[13] ?? ($r[11] ?? 0)), 4);
            $salvage   = round((float) ($r[22] ?? 0), 4);
            $openingDep = round((float) ($r[20] ?? 0), 4);
            $usefulLife = max(1, (int) ($r[17] ?? 60));

            $rawStatus = trim((string) ($r[27] ?? ''));
            $docStatus = trim((string) ($r[31] ?? ''));
            $isFully   = ((int) ($r[29] ?? 0)) === 1;

            if (strcasecmp($rawStatus, 'Sold') === 0) {
                $status = 'disposed';
            } elseif ($isFully) {
                $status = 'fully_depreciated';
            } elseif ($docStatus === 'مسودة' || strcasecmp($rawStatus, 'Draft') === 0) {
                $status = 'paused';
            } else {
                $status = 'active';
            }

            $notesParts = array_filter([
                $category !== '' ? "Category: {$category}" : null,
                trim((string) ($r[7] ?? '')) !== '' ? 'Supplier: ' . trim((string) $r[7]) : null,
                trim((string) ($r[30] ?? '')) !== '' ? 'Purchase Invoice: ' . trim((string) $r[30]) : null,
                trim((string) ($r[5] ?? '')) !== '' ? 'Location: ' . trim((string) $r[5]) : null,
            ]);

            $assetId = (int) DB::table('accounting_fixed_assets')->insertGetId([
                'entity_id'                          => $this->entityId,
                'asset_code'                         => mb_substr($assetCode, 0, 60),
                'name'                               => mb_substr(trim((string) ($r[1] ?? $assetCode)), 0, 255),
                'cost_center_id'                     => $costCenterId,
                'asset_account_id'                   => $assetAccId,
                'accumulated_depreciation_account_id' => $accumAccId,
                'depreciation_expense_account_id'    => $expAccId,
                'journal_id'                         => $this->generalJournalId,
                'acquisition_type'                   => 'purchase',
                'purchase_date'                      => $purchaseDate,
                'depreciation_start_date'            => $depStartDate,
                'purchase_cost'                      => $totalCost,
                'salvage_value'                      => $salvage,
                'opening_accumulated_depreciation'   => $openingDep,
                'accumulated_depreciation'           => $openingDep,
                'useful_life_months'                 => min($usefulLife, 65535),
                'execution_mode'                     => 'draft',
                'status'                             => $status,
                'notes'                              => $notesParts ? implode(' | ', $notesParts) : null,
                'created_by'                         => $this->userId,
                'updated_by'                         => $this->userId,
                'created_at'                         => $now,
                'updated_at'                         => $now,
            ]);

            $assetIds[$assetCode]   = $assetId;
            $assetCost[$assetId]    = $totalCost;
            $assetAccum[$assetId]   = $openingDep;
            $assetCount++;
        }

        $depCount = 0;
        $linkedJe = 0;
        $buffer = [];

        foreach ($depRows as $r) {
            $assetCode = trim((string) ($r[0] ?? ''));
            if (! isset($assetIds[$assetCode])) {
                continue;
            }
            $assetId = $assetIds[$assetCode];

            $depDate = $this->parseDate($r[5] ?? null);
            $periodKey = substr($depDate, 0, 7);
            $amount = round((float) ($r[6] ?? 0), 4);
            $accumAfter = round((float) ($r[7] ?? 0), 4);
            $nbvAfter = max(0.0, round(($assetCost[$assetId] ?? 0) - $accumAfter, 4));

            $jeRef = trim((string) ($r[8] ?? ''));
            $jeId = $jeRef !== '' ? ($this->entryIdByNo[$jeRef] ?? null) : null;
            if ($jeId) {
                $linkedJe++;
                if ($accumAfter > ($assetAccum[$assetId] ?? 0)) {
                    $assetAccum[$assetId] = $accumAfter;
                }
            }

            $buffer[] = [
                'fixed_asset_id'       => $assetId,
                'entity_id'            => $this->entityId,
                'period_number'        => max(1, (int) ($r[4] ?? 1)),
                'depreciation_date'    => $depDate,
                'period_key'           => $periodKey,
                'amount'               => $amount,
                'accumulated_after'    => $accumAfter,
                'net_book_value_after' => $nbvAfter,
                'status'               => $jeId ? 'posted' : 'pending',
                'journal_entry_id'     => $jeId,
                'processed_at'         => $jeId ? $now : null,
                'created_at'           => $now,
                'updated_at'           => $now,
            ];
            $depCount++;

            if (count($buffer) >= 1000) {
                DB::table('accounting_fixed_asset_depreciations')->insert($buffer);
                $buffer = [];
            }
        }
        if ($buffer) {
            DB::table('accounting_fixed_asset_depreciations')->insert($buffer);
        }

        // Sync posted accumulated_depreciation on each asset
        foreach ($assetAccum as $assetId => $accum) {
            DB::table('accounting_fixed_assets')
                ->where('id', $assetId)
                ->update(['accumulated_depreciation' => round($accum, 4)]);
        }

        return [
            'assets'        => $assetCount,
            'depreciations' => $depCount,
            'linked_je'     => $linkedJe,
        ];
    }

    // ------------------------------------------------------------------ helpers

    protected function extractAccountCode(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^(\d+)\b/', $raw, $m)) {
            return $m[1];
        }
        return $raw;
    }

    protected function parseDate(mixed $val): string
    {
        if (is_numeric($val)) {
            return ExcelDate::excelToDateTimeObject((float) $val)->format('Y-m-d');
        }
        $s = trim((string) $val);
        if ($s === '') {
            return '2026-01-01';
        }
        return Carbon::parse($s)->format('Y-m-d');
    }

    protected function nullableTrim(mixed $val, int $maxLen): ?string
    {
        $s = trim((string) ($val ?? ''));
        return $s !== '' ? mb_substr($s, 0, $maxLen) : null;
    }

    protected function normalizeKey(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    }
}
