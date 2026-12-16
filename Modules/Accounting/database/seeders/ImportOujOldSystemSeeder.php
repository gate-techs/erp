<?php

namespace Modules\Accounting\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;
use Modules\Accounting\Enums\CashAccountType;
use Modules\Accounting\Enums\CostCenterStatus;
use Modules\Accounting\Enums\CostCenterType;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Models\CashAccount;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\LockDate;

/**
 * يستورد بيانات النظام القديم (My Word / Ouj International) على الكيان الحالي (ENT-0001):
 *   شجرة الحسابات (537) + مراكز التكلفة + الدفاتر + الحسابات النقدية/البنكية + القيود (من ملف GL).
 *
 * يُشغَّل بعد AccountingResetSeeder:
 *   php artisan db:seed --class="Modules\Accounting\Database\Seeders\ImportOujOldSystemSeeder"
 *
 * كل شيء داخل transaction واحدة، والتحقق (أعداد + إجماليات + أرصدة كل حساب مقابل ميزان المراجعة)
 * يتم قبل الحفظ. أي اختلاف => rollback كامل. السؤال التفاعلي: "No" = تجربة (dry run) بدون حفظ.
 */
class ImportOujOldSystemSeeder extends Seeder
{
    private const ENTITY_CODE = 'ENT-0001';
    private const FISCAL_START = '2026-01-01';
    private const FISCAL_END = '2026-12-31';

    private const FILE_ACCOUNTS = 'file/بيانات My Word - الحسابات والأصناف والأصول.xlsx';
    private const FILE_GL = 'file/GL Full Export - Journal Format.xlsx';
    private const FILE_TB = 'file/Trial Balance Plus.xlsx';

    /** الأرقام المتوقعة (بعد استبعاد صف Total في آخر ملف GL). */
    private const EXPECT_ACCOUNTS = 537;
    private const EXPECT_GROUPS = 181;
    private const EXPECT_INACTIVE = 4;
    private const EXPECT_LINES = 13152;
    private const EXPECT_SOURCE_ENTRIES = 3423;
    private const EXPECT_TOTAL = 3584053.361;

    /** فرع (من الملف) => [كود, اسم عربي, اسم إنجليزي] */
    private const COST_CENTERS = [
        'Abu Fteira' => ['ABU-FTR', 'أبو فطيرة', 'Abu Fteira'],
        'Zahra'      => ['ZAHRA',   'الزهراء',   'Zahra'],
        'Main - MW'  => ['MAIN-MW', 'الإدارة الرئيسية - ماي وورد', 'Main - MW'],
        'General'    => ['GENERAL', 'عام',       'General'],
        'HQ'         => ['HQ',      'المقر الرئيسي', 'Head Quarters'],
        'Qusour'     => ['QUSOUR',  'القصور',    'Qusour'],
    ];

    private int $entityId;
    private ?int $userId = null;
    /** @var array<string,int> account code => id */
    private array $accountIds = [];
    /** @var array<string,int> branch name => cost center id */
    private array $costCenterIds = [];
    private ?int $fiscalYearId = null;
    private ?int $generalJournalId = null;

    public function run(): void
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        foreach ([self::FILE_ACCOUNTS, self::FILE_GL, self::FILE_TB] as $f) {
            if (! is_file(base_path($f))) {
                $this->command?->error("File not found: {$f}");
                return;
            }
        }

        $entity = Entity::where('code', self::ENTITY_CODE)->first();
        if (! $entity) {
            $this->command?->error('Entity ' . self::ENTITY_CODE . ' not found.');
            return;
        }
        $this->entityId = $entity->id;
        $this->userId = $entity->created_by ?: User::query()->value('id');

        $existing = DB::table('accounts')->where('entity_id', $this->entityId)->count()
            + DB::table('journal_entries')->where('entity_id', $this->entityId)->count();
        if ($existing > 0) {
            $this->command?->error("Entity still has accounting data ({$existing} rows). Run AccountingResetSeeder first.");
            return;
        }

        $commit = $this->command
            ? $this->command->confirm('Save to database? (No = dry run: everything is validated then rolled back)', false)
            : false;

        $this->command?->info('Reading Excel files...');
        $accountRows = $this->readAccountsSheet();
        $glRows = $this->readGl();
        $tbLedger = $this->readTrialBalanceLedger();

        $this->command?->info(count($accountRows) . ' accounts, ' . count($glRows) . ' GL lines, ' . count($tbLedger) . ' TB ledger rows read.');

        DB::beginTransaction();
        try {
            $this->importAccounts($accountRows);
            $this->importCostCenters();
            $this->importFiscalYearAndLocks();
            $this->importJournals();
            $stats = $this->importEntries($glRows);
            $this->importCashAccounts();
            $this->verify($tbLedger, $stats);

            if ($commit) {
                DB::commit();
                $this->command?->info('COMMITTED. Import finished and verified.');
            } else {
                DB::rollBack();
                $this->command?->warn('DRY RUN: all checks passed, nothing was saved.');
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->command?->error('FAILED, rolled back: ' . $e->getMessage());
            throw $e;
        }
    }

    // ------------------------------------------------------------------ readers

    private function sheet(string $file, ?string $sheetName = null): array
    {
        $path = base_path($file);
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        if ($sheetName) {
            $reader->setLoadSheetsOnly([$sheetName]);
        }
        $rows = $reader->load($path)->getActiveSheet()->toArray(null, false, false, false);
        array_shift($rows); // header

        return $rows;
    }

    private function readAccountsSheet(): array
    {
        $out = [];
        foreach ($this->sheet(self::FILE_ACCOUNTS, 'شجرة الحسابات') as $i => $r) {
            $code = trim((string) $r[0]);
            if ($code === '') {
                continue;
            }
            $parentCode = null;
            if (trim((string) $r[4]) !== '') {
                $parentCode = trim(explode(' - ', (string) $r[4])[0]);
            }
            $out[] = [
                'code'        => $code,
                'name'        => trim((string) $r[1]),
                'level'       => (int) $r[2],
                'parent_code' => $parentCode,
                'is_group'    => trim((string) $r[5]) === 'نعم',
                'root_type'   => strtolower(trim((string) $r[6])),
                'sub_type'    => trim((string) $r[8]),
                'inactive'    => trim((string) $r[10]) === 'نعم',
                'sort'        => $i + 1,
            ];
        }

        return $out;
    }

    private function readGl(): array
    {
        $out = [];
        foreach ($this->sheet(self::FILE_GL) as $r) {
            $no = trim((string) $r[0]);
            if ($no === '' || $no === 'Total') {
                continue; // صف الإجمالي في آخر الملف
            }
            $out[] = [
                'entry_no'  => $no,
                'date'      => ExcelDate::excelToDateTimeObject((float) $r[1])->format('Y-m-d'),
                'account'   => trim((string) $r[2]),
                'debit'     => round((float) $r[4], 3),
                'credit'    => round((float) $r[5], 3),
                'narration' => trim((string) $r[7]),
                'branch'    => trim((string) $r[8]),
                'party'     => trim((string) $r[9]),
                'reference' => trim((string) $r[10]),
            ];
        }

        return $out;
    }

    /** @return array<string,array{debit:float,credit:float}> */
    private function readTrialBalanceLedger(): array
    {
        $out = [];
        foreach ($this->sheet(self::FILE_TB) as $r) {
            if (trim((string) $r[1]) !== 'Ledger') {
                continue;
            }
            $code = trim(explode(' - ', (string) $r[0])[0]);
            $out[$code] = ['debit' => round((float) $r[4], 3), 'credit' => round((float) $r[5], 3)];
        }

        return $out;
    }

    // ------------------------------------------------------------------ accounts

    private function importAccounts(array $rows): void
    {
        $now = now();
        $types = ['asset', 'liability', 'equity', 'income', 'expense'];

        foreach ($rows as $a) {
            if (! in_array($a['root_type'], $types, true)) {
                throw new RuntimeException("Unknown root type '{$a['root_type']}' for account {$a['code']}");
            }

            $id = DB::table('accounts')->insertGetId([
                'entity_id'      => $this->entityId,
                'parent_id'      => null,
                'code'           => $a['code'],
                'account_type'   => $a['root_type'],
                'normal_balance' => in_array($a['root_type'], ['asset', 'expense'], true) ? 'debit' : 'credit',
                'level'          => $a['level'],
                'is_group'       => $a['is_group'],
                'allow_posting'  => ! $a['is_group'],
                'reconcile'      => in_array($a['sub_type'], ['Receivable', 'Payable'], true),
                'is_active'      => ! $a['inactive'],
                'is_deprecated'  => false,
                'sort_order'     => $a['sort'],
                'created_by'     => $this->userId,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $this->accountIds[$a['code']] = $id;

            [$ar, $en] = $this->splitName($a['name']);
            DB::table('account_translations')->insert([
                ['account_id' => $id, 'locale' => 'ar', 'name' => $ar, 'description' => null],
                ['account_id' => $id, 'locale' => 'en', 'name' => $en, 'description' => null],
            ]);
        }

        foreach ($rows as $a) {
            if ($a['parent_code'] === null) {
                continue;
            }
            if (! isset($this->accountIds[$a['parent_code']])) {
                throw new RuntimeException("Parent {$a['parent_code']} not found for account {$a['code']}");
            }
            DB::table('accounts')->where('id', $this->accountIds[$a['code']])
                ->update(['parent_id' => $this->accountIds[$a['parent_code']]]);
        }

        $this->command?->line(' - accounts: ' . count($rows));
    }

    /** "English - عربي" => [ar, en]. غير ذلك: الاسم كامل للغتين. */
    private function splitName(string $name): array
    {
        $pos = strrpos($name, ' - ');
        if ($pos !== false) {
            $left = trim(substr($name, 0, $pos));
            $right = trim(substr($name, $pos + 3));
            if (preg_match('/[A-Za-z]/', $left) && preg_match('/\p{Arabic}/u', $right) && ! preg_match('/\p{Arabic}/u', $left)) {
                return [$right, $left];
            }
        }

        return [$name, $name];
    }

    // ------------------------------------------------------------------ cost centers / fiscal year / locks

    private function importCostCenters(): void
    {
        foreach (self::COST_CENTERS as $branch => [$code, $ar, $en]) {
            $cc = CostCenter::create([
                'entity_id'  => $this->entityId,
                'parent_id'  => null,
                'branch_id'  => null,
                'code'       => $code,
                'type'       => CostCenterType::COST,
                'status'     => CostCenterStatus::ACTIVE,
                'created_by' => $this->userId,
            ]);
            $cc->translateOrNew('ar')->name = $ar;
            $cc->translateOrNew('en')->name = $en;
            $cc->save();
            $this->costCenterIds[$branch] = $cc->id;
        }
        $this->command?->line(' - cost centers: ' . count(self::COST_CENTERS));
    }

    private function importFiscalYearAndLocks(): void
    {
        $fy = FiscalYear::create([
            'entity_id'  => $this->entityId,
            'start_date' => self::FISCAL_START,
            'end_date'   => self::FISCAL_END,
            'status'     => 'open',
            'created_by' => $this->userId,
        ]);
        $fy->translateOrNew('ar')->name = 'السنة المالية 2026';
        $fy->translateOrNew('en')->name = 'Fiscal Year 2026';
        $fy->save();
        $this->fiscalYearId = $fy->id;

        // تواريخ الإقفال فاضية (ضروري لقبول القيود بتواريخ قديمة).
        LockDate::create([
            'entity_id'  => $this->entityId,
            'updated_by' => $this->userId,
        ]);
        $this->command?->line(' - fiscal year 2026 + empty lock dates');
    }

    // ------------------------------------------------------------------ journals

    private function importJournals(): void
    {
        $acc = fn (string $code): int => $this->accountIds[$code]
            ?? throw new RuntimeException("Journal default account {$code} not found in chart");

        $profit = $acc('4111141001'); // Other Revenue
        $loss = $acc('531120');       // Round Off

        $defs = [
            ['GJ',  JournalType::GENERAL, 'GJ/%Y/',  null,          false, 'قيود اليومية العامة', 'General Journal', 'الدفتر العام لقيود اليومية والقيود المستوردة من النظام القديم.'],
            ['INV', JournalType::SALE,    'INV/%Y/', '4111111001', false, 'فواتير المبيعات والرسوم', 'Customer Invoices & Fees', 'فواتير المبيعات والرسوم الدراسية وإشعارات الدائن.'],
            ['BILL', JournalType::PURCHASE, 'BILL/%Y/', '5211151005', false, 'فواتير الموردين والمشتريات', 'Vendor Bills & Purchases', 'فواتير الموردين والمشتريات وإشعارات المدين.'],
            ['PAY', JournalType::GENERAL, 'PAY/%Y/', null,          false, 'قيود الرواتب', 'Payroll Journal', 'دفتر قيود استحقاق وصرف الرواتب.'],
            ['CSH', JournalType::CASH,    'CSH/%Y/', '1111161001', true,  'الصندوق', 'Cash', 'نقدية بالصندوق.'],
            ['BYN', JournalType::BANK,    'BYN/%Y/', '1111151007', true,  'بنك بوبيان - ماي ورلد', 'Boubyan - My World', 'حساب 0973110001.'],
            ['BY2', JournalType::BANK,    'BY2/%Y/', '1111151009', true,  'بنك بوبيان الجديد', 'Boubyan - New', 'حساب 1016243001.'],
            ['KFH', JournalType::BANK,    'KFH/%Y/', '1111151008', true,  'بنك بيت التمويل الكويتي', 'Kuwait Finance House', 'حساب 01101119660.'],
        ];

        foreach ($defs as [$code, $type, $prefix, $defaultCode, $liquid, $ar, $en, $desc]) {
            $j = Journal::create([
                'entity_id'            => $this->entityId,
                'code'                 => $code,
                'type'                 => $type,
                'currency'             => 'KWD',
                'sequence_prefix'      => $prefix,
                'sequence_number_next' => 1,
                'refund_sequence'      => false,
                'payment_sequence'     => false,
                'default_account_id'   => $defaultCode ? $acc($defaultCode) : null,
                'suspense_account_id'  => null,
                'profit_account_id'    => $liquid ? $profit : null,
                'loss_account_id'      => $liquid ? $loss : null,
                'allow_manual_entries' => true,
                'reconcile'            => $liquid,
                'restrict_mode_hash_table' => false,
                'is_active'            => true,
                'created_by'           => $this->userId,
            ]);
            $j->translateOrNew('ar')->name = $ar;
            $j->translateOrNew('ar')->description = $desc;
            $j->translateOrNew('en')->name = $en;
            $j->translateOrNew('en')->description = $desc;
            $j->save();

            if ($code === 'GJ') {
                $this->generalJournalId = $j->id;
            }
        }
        $this->command?->line(' - journals: ' . count($defs));
    }

    private function importCashAccounts(): void
    {
        $defs = [
            ['CSH-MAIN', CashAccountType::CASH, 'CSH', '1111161001', null, null, 'الصندوق', 'Cash On Hand'],
            ['BNK-BYN',  CashAccountType::BANK, 'BYN', '1111151007', 'بنك بوبيان', '0973110001', 'بوبيان - ماي ورلد', 'Boubyan - My World'],
            ['BNK-BY2',  CashAccountType::BANK, 'BY2', '1111151009', 'بنك بوبيان', '1016243001', 'بوبيان الجديد', 'Boubyan - New'],
            ['BNK-KFH',  CashAccountType::BANK, 'KFH', '1111151008', 'بنك بيت التمويل الكويتي', '01101119660', 'بيت التمويل الكويتي', 'Kuwait Finance House'],
        ];

        foreach ($defs as [$code, $type, $journalCode, $accCode, $bank, $number, $ar, $en]) {
            $accountId = $this->accountIds[$accCode];
            $balance = (float) DB::table('journal_entry_lines')->where('account_id', $accountId)
                ->selectRaw('COALESCE(SUM(debit - credit), 0) as b')->value('b');

            $c = CashAccount::create([
                'entity_id'       => $this->entityId,
                'account_id'      => $accountId,
                'journal_id'      => Journal::where('entity_id', $this->entityId)->where('code', $journalCode)->value('id'),
                'type'            => $type,
                'code'            => $code,
                'bank_name'       => $bank,
                'account_number'  => $number,
                'currency'        => 'KWD',
                'opening_balance' => 0,
                'current_balance' => round($balance, 4),
                'is_active'       => true,
                'created_by'      => $this->userId,
            ]);
            $c->translateOrNew('ar')->name = $ar;
            $c->translateOrNew('en')->name = $en;
            $c->save();
        }
        $this->command?->line(' - cash/bank accounts: ' . count($defs));
    }

    // ------------------------------------------------------------------ entries

    /** @return array{source_entries:int,entries:int,lines:int,split:int,debit:float,credit:float} */
    private function importEntries(array $glRows): array
    {
        // التجميع بالقيد ثم بالتاريخ: 333 قيد في الملف سطوره بتواريخ مختلفة، والنظام الجديد له تاريخ واحد للقيد.
        $groups = [];
        $dates = [];
        foreach ($glRows as $l) {
            $groups[$l['entry_no']][$l['date']][] = $l;
            $dates[$l['entry_no']][$l['date']] = true;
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
                if (abs($td - $tc) > 0.0005) {
                    throw new RuntimeException("Entry {$number} is not balanced ({$td} vs {$tc})");
                }

                $narration = '';
                $reference = null;
                foreach ($lines as $l) {
                    $narration = $narration !== '' ? $narration : $l['narration'];
                    $reference = $reference ?? ($l['reference'] !== '' ? mb_substr($l['reference'], 0, 100) : null);
                }

                $entryId = DB::table('journal_entries')->insertGetId([
                    'entity_id'       => $this->entityId,
                    'fiscal_year_id'  => $this->fiscalYearId,
                    'journal_id'      => $this->generalJournalId,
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

                foreach ($lines as $order => $l) {
                    if (! isset($this->accountIds[$l['account']])) {
                        throw new RuntimeException("Entry {$entryNo}: account {$l['account']} not in chart");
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

        $this->command?->line(" - entries: {$entryCount} (from " . count($groups) . " source entries, {$split} split by date), lines: {$lineCount}");

        return [
            'source_entries' => count($groups),
            'entries'        => $entryCount,
            'lines'          => $lineCount,
            'split'          => $split,
            'debit'          => round($sumD, 3),
            'credit'         => round($sumC, 3),
        ];
    }

    // ------------------------------------------------------------------ verification

    private function verify(array $tbLedger, array $stats): void
    {
        $fail = [];
        $check = function (bool $ok, string $label) use (&$fail) {
            $this->command?->line(($ok ? '   [OK]   ' : '   [FAIL] ') . $label);
            if (! $ok) {
                $fail[] = $label;
            }
        };

        $this->command?->info('Verification:');

        $accounts = DB::table('accounts')->where('entity_id', $this->entityId);
        $check((clone $accounts)->count() === self::EXPECT_ACCOUNTS, 'accounts = ' . self::EXPECT_ACCOUNTS . ' (db: ' . (clone $accounts)->count() . ')');
        $check((clone $accounts)->where('is_group', true)->count() === self::EXPECT_GROUPS, 'group accounts = ' . self::EXPECT_GROUPS);
        $check((clone $accounts)->where('is_active', false)->count() === self::EXPECT_INACTIVE, 'inactive accounts = ' . self::EXPECT_INACTIVE);
        $check((clone $accounts)->whereNull('parent_id')->count() === 6, 'root accounts = 6');
        $check($stats['lines'] === self::EXPECT_LINES, 'GL lines = ' . self::EXPECT_LINES . " (got {$stats['lines']})");
        $check($stats['source_entries'] === self::EXPECT_SOURCE_ENTRIES, 'source entries = ' . self::EXPECT_SOURCE_ENTRIES . " (got {$stats['source_entries']})");
        $check(abs($stats['debit'] - self::EXPECT_TOTAL) < 0.001 && abs($stats['credit'] - self::EXPECT_TOTAL) < 0.001,
            'total debit = total credit = ' . number_format(self::EXPECT_TOTAL, 3) . " (got {$stats['debit']} / {$stats['credit']})");

        $dbLines = DB::table('journal_entry_lines')->count();
        $check($dbLines === self::EXPECT_LINES, "db lines = {$dbLines}");
        $check((int) DB::table('journal_entries')->where('entity_id', $this->entityId)->count() === $stats['entries'], 'db entries = ' . $stats['entries']);

        // مقارنة كل حساب حركي مع ميزان المراجعة
        $sums = DB::table('journal_entry_lines')
            ->join('accounts', 'accounts.id', '=', 'journal_entry_lines.account_id')
            ->selectRaw('accounts.code, ROUND(SUM(debit),3) as d, ROUND(SUM(credit),3) as c')
            ->groupBy('accounts.code')->get()->keyBy('code');

        $mismatch = [];
        foreach ($tbLedger as $code => $tb) {
            $d = (float) ($sums[$code]->d ?? 0);
            $c = (float) ($sums[$code]->c ?? 0);
            if (abs($d - $tb['debit']) > 0.0015 || abs($c - $tb['credit']) > 0.0015) {
                $mismatch[] = "{$code}: db {$d}/{$c} vs TB {$tb['debit']}/{$tb['credit']}";
            }
        }
        foreach ($sums as $code => $row) {
            if (! isset($tbLedger[$code]) && ((float) $row->d !== 0.0 || (float) $row->c !== 0.0)) {
                $mismatch[] = "{$code}: has movements but not in trial balance";
            }
        }
        $check($mismatch === [], 'per-account debit/credit match trial balance (' . count($tbLedger) . ' accounts)');
        foreach (array_slice($mismatch, 0, 10) as $m) {
            $this->command?->line("          {$m}");
        }

        if ($fail) {
            throw new RuntimeException('Verification failed: ' . implode(' | ', $fail));
        }
    }
}
