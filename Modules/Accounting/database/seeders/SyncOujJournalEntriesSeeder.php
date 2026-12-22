<?php

namespace Modules\Accounting\Database\Seeders;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\Entity;
use RuntimeException;

/**
 * تحديث القيود المحاسبية من شيت GL جديد (من النظام القديم) بدون مسح أي بيانات.
 *
 * على عكس ImportOujLatestAccountingSeeder (اللي بيمسح ويستورد كل حاجة من الأول)، ده:
 *   - يضيف القيود الجديدة اللي مش موجودة في قاعدة البيانات.
 *   - يصلّح القيود اللي اتحفظت متقرّبة لرقمين عشريين (من الشاشات القديمة) ويرجّعها 3 أرقام زي الإكسل.
 *   - يحدّث القيود اللي اتغيرت في الشيت (التاريخ/السطور/المبالغ/البيان...) مع الإبقاء على رقم الـ id،
 *     عشان روابط الأصول والإهلاك وفواتير المشتريات تفضل سليمة.
 *   - لا يلمس القيود المدخلة من النظام الجديد (ترقيم الدفاتر زي RCV/2026/00001).
 *   - القيود اللي اتشالت من الشيت: يعرضها بس. تتمسح فقط مع OUJ_SYNC_DELETE=1
 *     ولو مش مربوطة بأصل أو إهلاك أو فاتورة.
 *   - لو في ملف ميزان (Trial Balance) جنبه: يطابق قيود الشيت مع الميزان حساب حساب، ولو فيه فرق يلغي كل حاجة.
 *
 * الملفات (افتراضيًا آخر نسخة في مجلد file_2/، وممكن تغييرها):
 *   OUJ_GL_FILE="file/GL Full Export - Journal Format (2).xlsx"
 *   OUJ_TB_FILE="file/Trial Balance Plus (2).xlsx"   (اختياري — لو مش موجود يتخطى المطابقة)
 *
 * تجربة بدون حفظ (الافتراضي):
 *   php artisan db:seed --class="Modules\Accounting\Database\Seeders\SyncOujJournalEntriesSeeder" --force
 * التنفيذ الفعلي:
 *   OUJ_IMPORT_COMMIT=1 php artisan db:seed --class="Modules\Accounting\Database\Seeders\SyncOujJournalEntriesSeeder" --force
 */
class SyncOujJournalEntriesSeeder extends ImportOujLatestAccountingSeeder
{
    private const DEFAULT_GL = 'file_2/GL Full Export - Journal Format.xlsx';
    private const DEFAULT_TB = 'file_2/Trial Balance Plus.xlsx';

    /** Numbers the new system gives its own entries (journal sequence, e.g. RCV/2026/00001). */
    private const SYSTEM_NUMBER = '~^[A-Z]+/\d{4}/\d+$~';

    /** Tables whose rows point at a journal entry: an entry they use is never deleted. */
    private const ENTRY_REFERENCES = [
        ['accounting_fixed_assets', 'acquisition_journal_entry_id'],
        ['accounting_fixed_assets', 'disposal_journal_entry_id'],
        ['accounting_fixed_asset_depreciations', 'journal_entry_id'],
        ['inventory_purchase_invoices', 'journal_entry_id'],
        ['inventory_purchase_invoices', 'discount_journal_entry_id'],
        ['inventory_purchase_payments', 'journal_entry_id'],
        ['accounting_deferred_revenue_runs', 'journal_entry_id'],
    ];

    /** @var array<int, array{id:int, start:string, end:string}> */
    private array $fiscalYears = [];

    /**
     * Only restore entries saved rounded to 2 decimals: add nothing, delete nothing, change nothing else
     * (see FixOujRoundingFromExcelSeeder).
     */
    protected bool $roundingOnly = false;

    public function run(): void
    {
        $glFile = getenv('OUJ_GL_FILE') ?: self::DEFAULT_GL;
        $tbFile = getenv('OUJ_TB_FILE') ?: self::DEFAULT_TB;
        $glPath = is_file($glFile) ? $glFile : base_path($glFile);
        $tbPath = is_file($tbFile) ? $tbFile : base_path($tbFile);
        if (! is_file($glPath)) {
            throw new RuntimeException("GL file not found: {$glFile}");
        }
        $hasTb = is_file($tbPath);

        $entity = Entity::where('code', 'ENT-0001')->first()
            ?? Entity::first()
            ?? throw new RuntimeException('No accounting entity found.');
        $this->entityId = (int) $entity->id;
        $this->userId = User::query()->orderBy('id')->value('id');
        $this->loadExistingSetup();
        $this->fiscalYears = DB::table('fiscal_years')->where('entity_id', $this->entityId)
            ->get(['id', 'start_date', 'end_date'])
            ->map(fn ($f) => ['id' => (int) $f->id, 'start' => (string) $f->start_date, 'end' => (string) $f->end_date])
            ->all();

        $this->command?->info("Reading {$glFile} ...");
        $glRows = $this->readGlRows($glPath);
        $dates = array_column($glRows, 'date');
        $this->command?->line(' - GL lines: ' . count($glRows) . ' | dates ' . min($dates) . ' → ' . max($dates));
        $tbData = $hasTb ? $this->readTrialBalance($tbPath) : null;
        $this->command?->line($hasTb ? " - Trial balance: {$tbFile} (" . count($tbData['ledgers']) . ' ledger accounts)' : " - No trial balance file ({$tbFile}): verification skipped.");

        $commit = filter_var(getenv('OUJ_IMPORT_COMMIT') ?: false, FILTER_VALIDATE_BOOL);
        $allowDelete = filter_var(getenv('OUJ_SYNC_DELETE') ?: false, FILTER_VALIDATE_BOOL);
        $this->command?->warn('Database: [' . DB::getDatabaseName() . "] | Entity: [{$entity->code}]");
        if ($this->roundingOnly) {
            $this->command?->warn('ROUNDING ONLY: fixes amounts saved rounded to 2 decimals. Adds, deletes and other changes are skipped.');
        }
        $this->command?->warn($commit ? 'MODE: COMMIT (changes will be saved)' : 'MODE: DRY RUN (everything will be rolled back). Set OUJ_IMPORT_COMMIT=1 to save.');

        DB::beginTransaction();
        try {
            if (! $this->roundingOnly) {
                $this->ensureMissingCostCenters();
            }
            $this->ensureVoucherJournals();

            $stats = $this->sync($this->buildFileEntries($glRows), $allowDelete);

            if ($tbData && ! $this->roundingOnly) {
                $this->verifyFileEntriesAgainstTb($tbData, array_keys($stats['file_numbers']));
            }
            $this->recalculateCashAccountBalances();

            $this->command?->info('Summary:');
            if ($this->roundingOnly) {
                $this->command?->line(" - Rounding fixes: {$stats['rounding']}");
                $this->command?->line(" - Skipped (new in the file, or changed beyond rounding — use SyncOujJournalEntriesSeeder): {$stats['skipped']}");
                $this->command?->line(" - Unchanged: {$stats['unchanged']}");
            } else {
                $this->command?->line(" - Unchanged: {$stats['unchanged']}");
                $this->command?->line(" - Added:     {$stats['added']}");
                $this->command?->line(" - Updated:   {$stats['updated']} (of which rounding fixes: {$stats['rounding']})");
                $this->command?->line(" - Removed from file: {$stats['missing']} (deleted: {$stats['deleted']})");
                $this->command?->line(" - Entered in the new system (kept as is): {$stats['system']}");
            }

            if ($commit) {
                DB::commit();
                $this->command?->info('DONE! Changes committed.');
            } else {
                DB::rollBack();
                $this->command?->warn('DRY RUN complete — transaction rolled back. Nothing was changed.');
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Groups the file lines into entries, numbered as the full import numbers them
     * (an entry spread over several dates becomes "NO/1", "NO/2", ...).
     *
     * @return array<string, array{source:string, date:string, lines:array<int, array<string, mixed>>}>
     */
    private function buildFileEntries(array $glRows): array
    {
        $groups = [];
        foreach ($glRows as $l) {
            $groups[$l['entry_no']][$l['date']][] = $l;
        }

        $entries = [];
        foreach ($groups as $entryNo => $byDate) {
            ksort($byDate);
            $idx = 0;
            foreach ($byDate as $date => $lines) {
                $idx++;
                $number = count($byDate) > 1 ? "{$entryNo}/{$idx}" : (string) $entryNo;
                foreach ($lines as $l) {
                    if (! isset($this->accountIds[$l['account']])) {
                        throw new RuntimeException("Entry {$number}: account code [{$l['account']}] not found in Chart of Accounts — add it first.");
                    }
                }
                $td = round(array_sum(array_column($lines, 'debit')), 4);
                $tc = round(array_sum(array_column($lines, 'credit')), 4);
                if (abs($td - $tc) > 0.005) {
                    throw new RuntimeException("Entry {$number} is not balanced ({$td} vs {$tc})");
                }
                $entries[$number] = ['source' => (string) $entryNo, 'date' => $date, 'lines' => $lines];
            }
        }

        return $entries;
    }

    /** @return array{unchanged:int, added:int, updated:int, rounding:int, missing:int, deleted:int, system:int, file_numbers:array<string,true>} */
    private function sync(array $fileEntries, bool $allowDelete): array
    {
        $sourceNos = array_flip(array_unique(array_column($fileEntries, 'source')));

        $db = DB::table('journal_entries')->where('entity_id', $this->entityId)
            ->get(['id', 'entry_number', 'entry_date', 'journal_id', 'fiscal_year_id', 'reference', 'narration', 'deleted_at'])
            ->keyBy('entry_number');

        $linesByEntry = DB::table('journal_entry_lines')
            ->whereIn('journal_entry_id', $db->pluck('id'))
            ->orderBy('line_order')
            ->get(['journal_entry_id', 'account_id', 'cost_center_id', 'partner_name', 'description', 'debit', 'credit'])
            ->groupBy('journal_entry_id');

        $stats = ['unchanged' => 0, 'added' => 0, 'updated' => 0, 'rounding' => 0, 'skipped' => 0, 'missing' => 0, 'deleted' => 0, 'system' => 0, 'file_numbers' => []];
        $changes = [];

        foreach ($fileEntries as $number => $fe) {
            $stats['file_numbers'][$number] = true;
            $header = $this->headerFor($fe);
            $newLines = $this->linesFor($fe['lines']);
            $existing = $db[$number] ?? null;

            if (! $existing && $this->roundingOnly) {
                $stats['skipped']++;

                continue;
            }

            if (! $existing) {
                $id = (int) DB::table('journal_entries')->insertGetId($header + [
                    'entity_id' => $this->entityId, 'entry_number' => $number, 'entry_type' => 'manual',
                    'currency' => 'KWD', 'exchange_rate' => 1, 'status' => 'posted', 'is_balanced' => true,
                    'posted_at' => now(), 'posted_by' => $this->userId, 'is_reversal' => false,
                    'created_by' => $this->userId, 'created_at' => now(),
                ]);
                $this->insertLines($id, $newLines);
                $stats['added']++;
                $changes[] = "+ {$number} | {$fe['date']}";
                continue;
            }

            $oldLines = ($linesByEntry[$existing->id] ?? collect())->map(fn ($l) => (array) $l)->all();
            $same = $existing->deleted_at === null
                && (string) $existing->entry_date === $header['entry_date']
                && (int) $existing->journal_id === $header['journal_id']
                && (int) $existing->fiscal_year_id === $header['fiscal_year_id']
                && (string) $existing->reference === (string) $header['reference']
                && (string) $existing->narration === (string) $header['narration']
                && $this->signature($oldLines) === $this->signature($newLines);

            if ($same) {
                $stats['unchanged']++;
                continue;
            }

            // Saved rounded to 2 decimals (the old 2-decimal screens): only the fils differ from the file.
            $rounding = $this->signature($oldLines, 2) === $this->signature($newLines, 2) && $this->signature($oldLines) !== $this->signature($newLines);

            if ($this->roundingOnly) {
                if (! $rounding || $existing->deleted_at !== null) {
                    $stats['skipped']++;

                    continue;
                }
                // Amounts only: the entry's date, journal, narration and reference stay as they are.
                DB::table('journal_entries')->where('id', $existing->id)->update([
                    'total_debit' => $header['total_debit'], 'total_credit' => $header['total_credit'],
                    'updated_by' => $this->userId, 'updated_at' => now(),
                ]);
                DB::table('journal_entry_lines')->where('journal_entry_id', $existing->id)->delete();
                $this->insertLines((int) $existing->id, $newLines);
                $stats['rounding']++;
                $stats['updated']++;
                $changes[] = "~ {$number} | {$fe['date']} | " . $this->roundingDetail($oldLines, $newLines);

                continue;
            }

            DB::table('journal_entries')->where('id', $existing->id)->update($header + ['deleted_at' => null]);
            DB::table('journal_entry_lines')->where('journal_entry_id', $existing->id)->delete();
            $this->insertLines((int) $existing->id, $newLines);
            $stats['updated']++;
            if ($rounding) {
                $stats['rounding']++;
            }
            $changes[] = "~ {$number} | {$fe['date']}"
                . ($rounding ? ' (rounding fix: amounts back to 3 decimals as in the file)' : '')
                . ($existing->deleted_at ? ' (was deleted in the system, restored)' : '');
        }

        // Entries in the database that the file does not have.
        foreach ($db as $number => $e) {
            if ($this->roundingOnly) {
                break;
            }
            if (isset($fileEntries[$number]) || $e->deleted_at !== null) {
                continue;
            }
            $base = preg_replace('~/\d+$~', '', (string) $number);
            if (! isset($sourceNos[$base]) && preg_match(self::SYSTEM_NUMBER, (string) $number)) {
                $stats['system']++;          // entered in the new system: never touched

                continue;
            }
            $stats['missing']++;
            $refs = $this->referencesTo((int) $e->id);
            if ($allowDelete && $refs === []) {
                DB::table('journal_entry_lines')->where('journal_entry_id', $e->id)->delete();
                DB::table('journal_entries')->where('id', $e->id)->delete();
                $stats['deleted']++;
                $changes[] = "- {$number} | {$e->entry_date} (deleted)";
            } else {
                $why = $refs ? 'linked to ' . implode(', ', $refs) : 'set OUJ_SYNC_DELETE=1 to delete';
                $changes[] = "! {$number} | {$e->entry_date} not in file — kept ({$why})";
            }
        }

        if ($changes) {
            $this->command?->info('Changes (+ added, ~ updated, - deleted, ! needs attention):');
            foreach (array_slice($changes, 0, 200) as $c) {
                $this->command?->line("   {$c}");
            }
            if (count($changes) > 200) {
                $this->command?->line('   ... and ' . (count($changes) - 200) . ' more');
            }
        }

        return $stats;
    }

    private function headerFor(array $fe): array
    {
        $narration = '';
        $reference = null;
        foreach ($fe['lines'] as $l) {
            $narration = $narration !== '' ? $narration : $l['narration'];
            $reference = $reference ?? ($l['reference'] !== '' ? mb_substr($l['reference'], 0, 100) : null);
        }
        $total = round(array_sum(array_column($fe['lines'], 'debit')), 4);

        return [
            'fiscal_year_id'  => $this->fiscalYearFor($fe['date']),
            'journal_id'      => $this->journalFor($fe['lines']),
            'entry_date'      => $fe['date'],
            'accounting_date' => $fe['date'],
            'reference'       => $reference,
            'narration'       => $narration !== '' ? $narration : $fe['source'],
            'total_debit'     => $total,
            'total_credit'    => $total,
            'updated_by'      => $this->userId,
            'updated_at'      => now(),
        ];
    }

    private function fiscalYearFor(string $date): int
    {
        foreach ($this->fiscalYears as $fy) {
            if ($date >= $fy['start'] && $date <= $fy['end']) {
                return $fy['id'];
            }
        }

        return $this->fiscalYearId;
    }

    /** @return array<int, array<string, mixed>> */
    private function linesFor(array $lines): array
    {
        return array_map(fn ($l) => [
            'account_id'     => $this->accountIds[$l['account']],
            'cost_center_id' => $this->costCenterIds[$l['branch']] ?? null,
            'partner_name'   => $l['party'] !== '' ? mb_substr($l['party'], 0, 255) : null,
            'description'    => $l['narration'] !== '' ? mb_substr($l['narration'], 0, 500) : null,
            'debit'          => $l['debit'],
            'credit'         => $l['credit'],
        ], array_values($lines));
    }

    private function insertLines(int $entryId, array $lines): void
    {
        $now = now();
        $rows = [];
        foreach ($lines as $order => $l) {
            $rows[] = $l + [
                'journal_entry_id' => $entryId, 'currency' => 'KWD', 'reconciled' => false,
                'line_order' => $order, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('journal_entry_lines')->insert($rows);
    }

    /** "209.63 → 209.625" for each amount that changes. */
    private function roundingDetail(array $old, array $new): string
    {
        $amounts = fn (array $lines) => array_merge(
            ...array_map(fn ($l) => array_filter([(float) $l['debit'], (float) $l['credit']], fn ($v) => abs($v) > 0.00001), $lines)
        );
        $o = $amounts($old);
        $n = $amounts($new);
        sort($o);
        sort($n);
        $parts = [];
        foreach ($n as $i => $v) {
            $was = $o[$i] ?? 0.0;
            if (abs($was - $v) > 0.00001) {
                $parts[] = rtrim(rtrim(number_format($was, 3, '.', ''), '0'), '.') . ' → ' . number_format($v, 3, '.', '');
            }
        }

        return implode(', ', array_unique($parts));
    }

    /** Order-insensitive fingerprint of an entry's lines, amounts to $decimals places. */
    private function signature(array $lines, int $decimals = 3): string
    {
        $keys = array_map(fn ($l) => implode('|', [
            (int) $l['account_id'],
            (int) ($l['cost_center_id'] ?? 0),
            (string) ($l['partner_name'] ?? ''),
            (string) ($l['description'] ?? ''),
            number_format(round((float) $l['debit'], $decimals), $decimals, '.', ''),
            number_format(round((float) $l['credit'], $decimals), $decimals, '.', ''),
        ]), $lines);
        sort($keys);

        return implode("\n", $keys);
    }

    /** @return array<int, string> the tables that point at this entry */
    private function referencesTo(int $entryId): array
    {
        $refs = [];
        foreach (self::ENTRY_REFERENCES as [$table, $col]) {
            if (\Illuminate\Support\Facades\Schema::hasColumn($table, $col) && DB::table($table)->where($col, $entryId)->exists()) {
                $refs[] = $table;
            }
        }

        return array_values(array_unique($refs));
    }

    /** Compares the entries that come from the file (not those entered in the new system) with the trial balance. */
    private function verifyFileEntriesAgainstTb(array $tbData, array $numbers): void
    {
        $this->command?->info('Verifying file entries against the trial balance:');

        $sums = collect();
        foreach (array_chunk($numbers, 2000) as $chunk) {
            $part = DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('e.entity_id', $this->entityId)->whereNull('e.deleted_at')
                ->whereIn('e.entry_number', $chunk)
                ->groupBy('a.code')
                ->selectRaw('a.code, SUM(l.debit) d, SUM(l.credit) c')
                ->get();
            foreach ($part as $r) {
                $prev = $sums[$r->code] ?? [0.0, 0.0];
                $sums[$r->code] = [$prev[0] + (float) $r->d, $prev[1] + (float) $r->c];
            }
        }

        $mismatches = [];
        foreach ($tbData['ledgers'] as $code => $tb) {
            [$d, $c] = $sums[$code] ?? [0.0, 0.0];
            if (abs($d - $tb['debit']) > 0.005 || abs($c - $tb['credit']) > 0.005) {
                $mismatches[] = "{$code}: entries " . round($d, 3) . '/' . round($c, 3) . " vs TB {$tb['debit']}/{$tb['credit']}";
            }
        }
        foreach ($sums as $code => [$d, $c]) {
            if (! isset($tbData['ledgers'][$code]) && (abs($d) > 0.0005 || abs($c) > 0.0005)) {
                $mismatches[] = "{$code}: has movements (" . round($d, 3) . '/' . round($c, 3) . ') but missing from TB';
            }
        }

        $td = round($sums->sum(fn ($x) => $x[0]), 3);
        $tc = round($sums->sum(fn ($x) => $x[1]), 3);
        $this->command?->line("   Totals: entries {$td} / {$tc} vs TB {$tbData['total_debit']} / {$tbData['total_credit']}");

        if ($mismatches) {
            foreach (array_slice($mismatches, 0, 15) as $m) {
                $this->command?->line("   [FAIL] {$m}");
            }
            throw new RuntimeException('Trial balance verification failed for ' . count($mismatches) . ' accounts — nothing was saved.');
        }
        $this->command?->line('   [OK] All ' . count($tbData['ledgers']) . ' ledger accounts match the trial balance.');
    }
}
