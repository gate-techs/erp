<?php

namespace Modules\Nursery\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Brings the student fee screens in line with the old system (My Word workbook), year 2026-2027:
 *  - every approved form of a student that exists in the system gets its fee lines (registration / tuition,
 *    activities, trips) and its real receipts (sheet "مراجع المدفوعات") as paid rows, with their real dates;
 *  - what is still owed is spread over the form's installment schedule as unpaid rows (due date = payment_date);
 *  - withdrawn students: receipts only, nothing left owed, and a withdrawal request recording the old-system date.
 *
 * Never changes students, civil ids, parents or classes. Never creates students (missing ones are reported).
 * Never touches journal entries: imported rows carry payment_method "Imported", which the student billing
 * posting skips because those receipts are already in the imported journal.
 * Only fee_payments rows marked "Imported" / "Pending" (created by the old import) are replaced; payments
 * made in the new system are kept and reported.
 *
 *   Dry run:  php artisan db:seed --class="Modules\Nursery\Database\Seeders\SyncOujStudentFeesFromWorkbookSeeder" --force
 *   Commit:   OUJ_FEES_COMMIT=1 php artisan db:seed --class="Modules\Nursery\Database\Seeders\SyncOujStudentFeesFromWorkbookSeeder" --force
 */
class SyncOujStudentFeesFromWorkbookSeeder extends Seeder
{
    private const FILES = [
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم (1).xlsx',
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم.xlsx',
    ];

    private const YEAR = '2026-2027';
    private const IMPORT_METHODS = ['Imported', 'Pending'];

    /** Workbook branch => Arabic branch name fragment. */
    private const BRANCHES = ['Abu Fteira' => 'فطيرة', 'Zahra' => 'الزهراء'];

    /** Workbook stage => stage id used by semester_fees (Toddlers 2, Pre-KG 3, KG1 4, KG2 5). */
    private const STAGES = ['toddlers' => 2, 'pre-kg' => 3, 'kg1' => 4, 'kg 1' => 4, 'kg2' => 5, 'kg 2' => 5];

    /** Extra fee definitions created (inactive, so parents cannot pick them) for form types the system lacks. */
    private const EXTRA_FEES = [
        'School Activity' => ['رسوم الأنشطة', 'Activities Fees'],
        'School Trips'    => ['رسوم الرحلات والمخيمات', 'Trips & Camps Fees'],
    ];

    /** @var array<string, int|string> */
    public array $report = [];

    /** @var array<int, string> */
    private array $notes = [];

    private int $semesterId;

    public function run(): void
    {
        $commit = filter_var(getenv('OUJ_FEES_COMMIT') ?: false, FILTER_VALIDATE_BOOL);
        $sheets = $this->readWorkbook();

        DB::beginTransaction();
        try {
            $this->sync($sheets);
            $commit ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->command?->table(['step', 'result'], collect($this->report)->map(fn ($v, $k) => [$k, $v])->values()->all());
        foreach (array_slice($this->notes, 0, 60) as $n) {
            $this->command?->line("  - {$n}");
        }
        if (count($this->notes) > 60) {
            $this->command?->line('  ... ' . (count($this->notes) - 60) . ' more');
        }
        $this->command?->{$commit ? 'info' : 'warn'}($commit ? 'Done: changes saved.' : 'DRY RUN: nothing was saved. Set OUJ_FEES_COMMIT=1 to save.');
    }

    /** @return array<string, array<int, array<int, mixed>>> */
    private function readWorkbook(): array
    {
        $file = collect(self::FILES)->map(fn ($f) => base_path($f))->first(fn ($f) => is_file($f))
            ?? throw new RuntimeException('Workbook not found in file/.');
        $reader = IOFactory::createReaderForFile($file);
        $reader->setReadDataOnly(true);
        $names = ['استمارات التسجيل', 'مكوّنات الرسوم', 'جدول الأقساط', 'مراجع المدفوعات', 'المدفوعات', 'الطلاب'];
        $reader->setLoadSheetsOnly($names);
        $book = $reader->load($file);
        $out = [];
        foreach ($names as $n) {
            $rows = $book->getSheetByName($n)->toArray(null, true, false, false);
            array_shift($rows);
            $out[$n] = array_values(array_filter($rows, fn ($r) => trim((string) ($r[0] ?? '')) !== ''));
        }

        return $out;
    }

    private function sync(array $sheets): void
    {
        $t = fn ($v) => trim((string) $v);
        $approved = fn ($r, $col) => $t($r[$col] ?? '') === 'معتمد';

        $this->semesterId = (int) (DB::table('semester_fees')->whereNull('deleted_at')->where('status', 1)->value('semester_id')
            ?? throw new RuntimeException('No semester fees defined.'));
        $branchIds = [];
        foreach (self::BRANCHES as $label => $fragment) {
            $branchIds[$label] = (int) (DB::table('nursery_branch_translations')->where('locale', 'ar')->where('name', 'like', "%{$fragment}%")->value('nursery_branch_id')
                ?? throw new RuntimeException("Branch {$label} not found."));
        }

        // Receipts allocated to each form, with date and method.
        $method = [];
        foreach ($sheets['المدفوعات'] as $p) {
            $method[$t($p[0])] = trim($t($p[7]) . ' ' . $t($p[8]));
        }
        $receipts = [];
        foreach ($sheets['مراجع المدفوعات'] as $r) {
            if ($approved($r, 12) && $t($r[6]) === 'Fees' && (float) $r[11] > 0) {
                $receipts[$t($r[7])][] = ['no' => $t($r[0]), 'date' => $this->date($r[1]), 'amount' => round((float) $r[11], 3), 'method' => $method[$t($r[0])] ?? $t($r[5])];
            }
        }
        $installments = [];
        foreach ($sheets['جدول الأقساط'] as $i) {
            if ($approved($i, 13)) {
                $installments[$t($i[0])][] = ['date' => $this->date($i[6]), 'amount' => round((float) $i[7], 3)];
            }
        }
        $registration = [];
        foreach ($sheets['مكوّنات الرسوم'] as $c) {
            if ($approved($c, 19) && str_starts_with($t($c[7]), 'Registration')) {
                $registration[$t($c[0])] = ($registration[$t($c[0])] ?? 0) + round((float) $c[14], 3);
            }
        }

        $students = $this->studentIndex();
        $resolved = $this->matchStudents($sheets['الطلاب'], $students);
        // Forms the old import already linked to a student (also deleted ones): keep that student.
        $linked = DB::table('fee_payments as fp')->join('student_semester_fees as ssf', 'ssf.id', '=', 'fp.student_semester_fee_id')
            ->join('students as s', 's.id', '=', 'ssf.student_id')->whereIn('fp.payment_method', self::IMPORT_METHODS)
            ->get(['fp.invoice_key', 's.id', 's.parent_id', 's.branch_id', 's.stage_id', 's.classroom_id', 's.nursery_id', 's.civil_id', 's.deleted_at'])
            ->keyBy('invoice_key');
        $stats = ['forms_synced' => 0, 'paid_rows' => 0, 'unpaid_rows' => 0, 'paid_total' => 0.0, 'unpaid_total' => 0.0, 'withdrawn_forms' => 0, 'withdrawal_requests_created' => 0];
        $skipped = ['other_year' => 0, 'student_not_found' => 0];
        $missingStudents = [];

        foreach ($sheets['استمارات التسجيل'] as $f) {
            if (! $approved($f, 28)) {
                continue;
            }
            $formNo = $t($f[0]);
            if ($t($f[6]) !== self::YEAR) {
                $skipped['other_year']++;
                continue;
            }
            $student = $resolved[$t($f[2])] ?? $students['code'][$t($f[2])] ?? $students['name'][$this->norm($f[3])] ?? $linked[$formNo] ?? null;
            if (! $student) {
                $skipped['student_not_found']++;
                $missingStudents[$t($f[2])] = $t($f[2]) . ' ' . $t($f[3]) . ($t($f[27]) !== '' ? ' [withdrawn]' : '');
                continue;
            }
            $branchId = $branchIds[$t($f[5])] ?? (int) $student->branch_id;
            $type = $t($f[9]);
            $total = round((float) $f[18], 3);
            $remaining = round((float) $f[20], 3);
            $withdrawn = $t($f[27]) !== '';

            // Fee lines: registration + tuition for school expenses, a single line otherwise.
            $lines = [];
            if ($type === 'School Expenses') {
                $stageId = self::STAGES[mb_strtolower($t($f[7]))] ?? (int) $student->stage_id;
                $reg = min($total, (float) ($registration[$formNo] ?? 0));
                $lines[] = ['fee' => $this->semesterFee($branchId, null, 'registration'), 'amount' => $reg];
                $lines[] = ['fee' => $this->semesterFee($branchId, $stageId, 'tuition'), 'amount' => round($total - $reg, 3)];
            } else {
                $lines[] = ['fee' => $this->semesterFee($branchId, null, $type), 'amount' => $total];
            }
            // Drop a zero registration line; always keep the last (main) line.
            $last = end($lines);
            $lines = array_values(array_filter($lines, fn ($l) => $l['amount'] > 0.0005)) ?: [$last];

            // Replace only what the old import created for this form.
            DB::table('fee_payments')->where('invoice_key', $formNo)->whereIn('payment_method', self::IMPORT_METHODS)->delete();

            $userId = (int) ($student->parent_id ?: 0) ?: null;
            foreach ($lines as &$line) {
                $line['ssf'] = $this->studentFee((int) $student->id, $line['fee'], $userId);
                $line['left'] = $line['amount'];
            }
            unset($line);

            // Paid rows: real receipts, filling registration first, then tuition.
            $paid = 0.0;
            foreach ($receipts[$formNo] ?? [] as $rc) {
                $amount = $rc['amount'];
                foreach ($lines as $k => &$line) {
                    $isLast = $k === array_key_last($lines);
                    $take = $isLast ? $amount : min($amount, max(0, $line['left']));
                    if ($take <= 0.0005) {
                        continue;
                    }
                    $this->payment($line['ssf'], $userId, $formNo, $take, $rc['date'], true, $rc['no'], $rc['method']);
                    $line['left'] = round($line['left'] - $take, 3);
                    $amount = round($amount - $take, 3);
                    $stats['paid_rows']++;
                    if ($amount <= 0.0005) {
                        break;
                    }
                }
                unset($line);
                $paid += $rc['amount'];
            }
            $stats['paid_total'] += $paid;

            if ($withdrawn) {
                $stats['withdrawn_forms']++;
                $stats['withdrawal_requests_created'] += $this->withdrawal($student, $t($f[27]), $remaining, $formNo);
            } elseif ($remaining > 0.0005) {
                // Still owed: on the installments not covered by what was paid, earliest first.
                $due = $this->dueSchedule($installments[$formNo] ?? [], $total, $remaining, $this->date($f[15]) ?: $this->date($f[1]));
                $lineIdx = 0;
                foreach ($due as [$date, $amount]) {
                    while ($amount > 0.0005) {
                        while ($lineIdx < count($lines) - 1 && $lines[$lineIdx]['left'] <= 0.0005) {
                            $lineIdx++;
                        }
                        $line = &$lines[$lineIdx];
                        $isLast = $lineIdx === count($lines) - 1;
                        $take = $isLast ? $amount : min($amount, $line['left']);
                        $this->payment($line['ssf'], $userId, $formNo, $take, $date, false);
                        $line['left'] = round($line['left'] - $take, 3);
                        $amount = round($amount - $take, 3);
                        $stats['unpaid_rows']++;
                        $stats['unpaid_total'] += $take;
                        unset($line);
                    }
                }
            }
            $stats['forms_synced']++;
        }

        $kept = DB::table('fee_payments')->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('payment_method')->orWhereNotIn('payment_method', self::IMPORT_METHODS))->count();
        $this->report = $this->report + $stats + [
            'paid_total' => round($stats['paid_total'], 3),
            'unpaid_total' => round($stats['unpaid_total'], 3),
            'skipped_other_years' => $skipped['other_year'],
            'skipped_student_not_in_system' => $skipped['student_not_found'],
            'payments_from_new_system_kept' => $kept,
        ];
        $this->report['paid_total'] = round($stats['paid_total'], 3);
        $this->report['unpaid_total'] = round($stats['unpaid_total'], 3);
        foreach ($missingStudents as $m) {
            $this->notes[] = "Student not in the system, forms skipped: {$m}";
        }
    }

    /**
     * Old-system student code => system student, matched in order: code kept in civil_id, real civil id,
     * Arabic or English name, then a close Arabic name (typos) confirmed by the same branch or birth date.
     *
     * @return array<string, object>
     */
    private function matchStudents(array $sheetStudents, array $index): array
    {
        $t = fn ($v) => trim((string) $v);
        $all = $index['all'];
        $byCivil = $byEn = [];
        foreach ($all as $r) {
            if ($t($r->civil_id) !== '') {
                $byCivil[$t($r->civil_id)][] = $r;
            }
            if ($t($r->name_en) !== '') {
                $byEn[mb_strtolower($this->norm($r->name_en))][] = $r;
            }
        }
        $branchOf = [];
        foreach (self::BRANCHES as $label => $fragment) {
            $branchOf[$label] = (int) DB::table('nursery_branch_translations')->where('locale', 'ar')->where('name', 'like', "%{$fragment}%")->value('nursery_branch_id');
        }
        $out = [];
        $how = [];
        foreach ($sheetStudents as $x) {
            $code = $t($x[0]);
            $one = fn ($list) => is_array($list) && count($list) === 1 ? $list[0] : null;
            $hit = $index['code'][$code] ?? null;
            $via = $hit ? 'code' : null;
            if (! $hit && $t($x[3]) !== '' && ($hit = $one($byCivil[$t($x[3])] ?? null))) {
                $via = 'civil_id';
            }
            if (! $hit && ($hit = $index['name'][$this->norm($x[1])] ?? null)) {
                $via = 'name';
            }
            if (! $hit && $t($x[2]) !== '' && ($hit = $one($byEn[mb_strtolower($this->norm($x[2]))] ?? null))) {
                $via = 'english_name';
            }
            if (! $hit) {
                $best = null;
                $score = 0;
                foreach ($all as $r) {
                    similar_text($this->norm($x[1]), $this->norm($r->student_name), $p);
                    if ($p > $score) {
                        [$score, $best] = [$p, $r];
                    }
                }
                $dob = $this->date($x[4]);
                if ($best && $score >= 90 && ((int) $best->branch_id === ($branchOf[$t($x[7])] ?? -1) || ($dob && $best->birth_date === $dob))) {
                    [$hit, $via] = [$best, 'close_name'];
                }
                // English name close enough and the same birth date (students entered in English only).
                if (! $hit && $dob && $t($x[2]) !== '') {
                    foreach ($all as $r) {
                        similar_text(mb_strtolower($this->norm($x[2])), mb_strtolower($this->norm($r->name_en ?: $r->student_name)), $p);
                        if ($p >= 80 && $r->birth_date === $dob) {
                            [$hit, $via] = [$r, 'english_name_and_birth_date'];
                            break;
                        }
                    }
                }
            }
            if ($hit) {
                $out[$code] = $hit;
                $how[$via] = ($how[$via] ?? 0) + 1;
            }
        }
        foreach ($how as $k => $n) {
            $this->report["students_matched_by_{$k}"] = $n;
        }

        return $out;
    }

    /** Students by old-system code (stored in civil_id) and by normalized Arabic name. */
    private function studentIndex(): array
    {
        $rows = DB::table('students as s')->leftJoin('student_translations as t', fn ($j) => $j->on('t.student_id', '=', 's.id')->where('t.locale', 'ar'))
            ->leftJoin('student_translations as te', fn ($j) => $j->on('te.student_id', '=', 's.id')->where('te.locale', 'en'))
            ->whereNull('s.deleted_at')->get(['s.id', 's.parent_id', 's.branch_id', 's.stage_id', 's.classroom_id', 's.nursery_id', 's.civil_id', 's.birth_date', 't.student_name', 'te.student_name as name_en']);
        $code = $name = $dupe = [];
        foreach ($rows as $r) {
            if (preg_match('/^S\d+$/', (string) $r->civil_id)) {
                $code[$r->civil_id] = $r;
            }
            $n = $this->norm($r->student_name);
            if ($n !== '') {
                isset($name[$n]) ? $dupe[$n] = true : $name[$n] = $r;
            }
        }

        return ['code' => $code, 'name' => array_diff_key($name, $dupe), 'all' => $rows->all()];
    }

    private function semesterFee(int $branchId, ?int $stageId, string $kind): int
    {
        static $cache = [];
        $key = "{$branchId}|{$stageId}|{$kind}";
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        if ($kind === 'registration' || $kind === 'tuition') {
            $id = DB::table('semester_fees')->whereNull('deleted_at')->where('semester_id', $this->semesterId)->where('branch_id', $branchId)
                ->when($stageId, fn ($q) => $q->where('stage_id', $stageId), fn ($q) => $q->whereNull('stage_id'))->orderByDesc('status')->value('id');
            if (! $id) {
                throw new RuntimeException("No {$kind} fee for branch {$branchId} stage {$stageId}.");
            }

            return $cache[$key] = (int) $id;
        }

        [$ar, $en] = self::EXTRA_FEES[$kind] ?? throw new RuntimeException("Unknown form type {$kind}.");
        $branchName = (string) DB::table('nursery_branch_translations')->where('nursery_branch_id', $branchId)->where('locale', 'ar')->value('name');
        $title = "{$ar} - 2026/2027 ({$branchName})";
        $id = DB::table('semester_fees as f')->join('semester_fee_translations as t', 't.semester_fee_id', '=', 'f.id')
            ->whereNull('f.deleted_at')->where('f.branch_id', $branchId)->where('t.locale', 'ar')->where('t.title', $title)->value('f.id');
        if (! $id) {
            $id = DB::table('semester_fees')->insertGetId([
                'nursery_id' => DB::table('nursery_branches')->where('id', $branchId)->value('nursery_id'), 'branch_id' => $branchId,
                'semester_id' => $this->semesterId, 'stage_id' => null, 'fee' => 0, 'sort' => 99, 'status' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('semester_fee_translations')->insert([
                ['semester_fee_id' => $id, 'locale' => 'ar', 'title' => $title],
                ['semester_fee_id' => $id, 'locale' => 'en', 'title' => "{$en} - 2026/2027"],
            ]);
            $this->report['fee_types_created'] = ($this->report['fee_types_created'] ?? 0) + 1;
        }

        return $cache[$key] = (int) $id;
    }

    private function studentFee(int $studentId, int $semesterFeeId, ?int $userId): int
    {
        $id = DB::table('student_semester_fees')->whereNull('deleted_at')->where('student_id', $studentId)->where('semester_fee_id', $semesterFeeId)->value('id');

        return (int) ($id ?: DB::table('student_semester_fees')->insertGetId([
            'user_id' => $userId, 'semester_fee_id' => $semesterFeeId, 'student_id' => $studentId, 'months_count' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function payment(int $ssfId, ?int $userId, string $formNo, float $amount, string $date, bool $paid, ?string $receiptNo = null, ?string $method = null): void
    {
        DB::table('fee_payments')->insert([
            'student_semester_fee_id' => $ssfId, 'user_id' => $userId, 'amount' => round($amount, 3), 'payment_date' => $date,
            'invoice_key' => $formNo, 'transaction_id' => $receiptNo, 'track_id' => $method ? mb_substr($method, 0, 190) : null,
            'payment_method' => $paid ? 'Imported' : 'Pending', 'payment_status' => $paid ? 'PAID' : 'UNPAID',
            'is_paid' => $paid ? 1 : 0, 'is_cancelled' => 0, 'is_refunded' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Unpaid part of the schedule: installments are consumed by what was paid (total - remaining), earliest first;
     * the rest is what is still due on each date. Any rounding gap goes on the last date.
     *
     * @return array<int, array{0: string, 1: float}>
     */
    private function dueSchedule(array $installments, float $total, float $remaining, string $fallbackDate): array
    {
        usort($installments, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $covered = round($total - $remaining, 3);
        $due = [];
        foreach ($installments as $i) {
            $use = min($covered, $i['amount']);
            $covered = round($covered - $use, 3);
            $left = round($i['amount'] - $use, 3);
            if ($left > 0.0005) {
                $due[] = [$i['date'], $left];
            }
        }
        $sum = round(array_sum(array_column($due, 1)), 3);
        if (! $due) {
            return [[$fallbackDate, $remaining]];
        }
        $due[count($due) - 1][1] = round($due[count($due) - 1][1] + ($remaining - $sum), 3);

        return array_values(array_filter($due, fn ($d) => $d[1] > 0.0005));
    }

    /** Records the old-system withdrawal once per student (does not change the student itself). */
    private function withdrawal(object $student, string $raw, float $remaining, string $formNo): int
    {
        $date = preg_match('/(\d{4}-\d{2}-\d{2})/', $raw, $m) ? $m[1] : null;
        $note = 'منسحب في النظام القديم (My Word)' . ($date ? " بتاريخ {$date}" : '') . " - استمارة {$formNo}";
        if ($remaining < -0.0005) {
            $note .= ' - مبلغ مستحق للاسترداد: ' . number_format(abs($remaining), 3) . ' د.ك';
            $this->notes[] = "Refund due to withdrawn student #{$student->id} ({$formNo}): " . number_format(abs($remaining), 3);
        }
        if (! empty($student->deleted_at) || DB::table('student_withdrawal_requests')->whereNull('deleted_at')->where('student_id', $student->id)->exists()) {
            return 0;
        }
        DB::table('student_withdrawal_requests')->insert([
            'nursery_id' => $student->nursery_id, 'branch_id' => $student->branch_id, 'student_id' => $student->id,
            'civil_id' => $student->civil_id, 'classroom_id' => $student->classroom_id, 'parent_id' => $student->parent_id,
            'reason_for_cancellation' => 'مستورد من النظام القديم', 'date' => $date, 'management_report' => $note,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return 1;
    }

    private function date(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return is_numeric($v) ? ExcelDate::excelToDateTimeObject($v)->format('Y-m-d') : substr(trim((string) $v), 0, 10);
    }

    private function norm(mixed $s): string
    {
        return preg_replace('/\s+/u', ' ', str_replace(['أ', 'إ', 'آ', 'ة', 'ى', 'ـ', 'عبد ال'], ['ا', 'ا', 'ا', 'ه', 'ي', '', 'عبدال'], trim((string) $s)));
    }
}
