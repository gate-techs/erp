<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Settings\Models\PrintTemplate;
use Modules\Settings\Models\Setting;

/**
 * Student collection reports.
 *
 * Every query in this service reads the other system's tables and nothing else:
 * no insert, update or delete happens here, ever. The accounting module owns
 * none of these rows.
 *
 * The legacy schema stores what we need with two gaps that are handled openly:
 *   - fee_payments.payment_method holds placeholders ("Imported", "Pending")
 *     for rows imported from the old system, so those fall into a "not set"
 *     bucket instead of being invented;
 *   - an unpaid fee_payments row carries its due date in payment_date, which is
 *     what the overdue report counts from.
 */
class StudentCollectionReportsService
{
    public const NOT_SET = 'غير محدد';

    protected const PLACEHOLDER_METHODS = ['imported', 'pending', 'none', ''];

    //==================================================================
    // Schema awareness
    //==================================================================

    /**
     * @return array<string, bool>
     */
    public function schemaStatus(): array
    {
        $tables = [
            'students' => 'students',
            'student_translations' => 'student_translations',
            'fee_payments' => 'fee_payments',
            'student_semester_fees' => 'student_semester_fees',
            'semester_fees' => 'semester_fees',
            'semester_fee_translations' => 'semester_fee_translations',
            'users' => 'users',
            'branches' => 'branches',
            'nurseries' => 'nurseries',
        ];

        $status = [];

        foreach ($tables as $key => $table) {
            $status[$key] = Schema::hasTable($table);
        }

        return $status;
    }

    public function isAvailable(): bool
    {
        $status = $this->schemaStatus();

        return $status['fee_payments'] && $status['student_semester_fees'] && $status['semester_fees'];
    }

    //==================================================================
    // Filters
    //==================================================================

    public function filters(array $input): array
    {
        $from = !empty($input['from_date']) ? Carbon::parse($input['from_date']) : Carbon::now()->startOfMonth();
        $to = !empty($input['to_date']) ? Carbon::parse($input['to_date']) : Carbon::now();

        return [
            'from_date' => $from->toDateString(),
            'to_date' => $to->toDateString(),
            'branch_id' => !empty($input['branch_id']) ? (int) $input['branch_id'] : null,
            'nursery_id' => !empty($input['nursery_id']) ? (int) $input['nursery_id'] : null,
            'student_id' => !empty($input['student_id']) ? (int) $input['student_id'] : null,
        ];
    }

    public function branches(): array
    {
        if (!Schema::hasTable('branches')) {
            return [];
        }

        return DB::table('branches')
            ->select('branches.id')
            ->when(Schema::hasTable('branch_translations'), function ($query) {
                $query->leftJoin('branch_translations as bt', function ($join) {
                    $join->on('bt.branch_id', '=', 'branches.id')->where('bt.locale', '=', 'ar');
                })->addSelect('bt.name as name_ar');
            })
            ->when(!Schema::hasTable('branch_translations'), function ($query) {
                $query->addSelect(DB::raw('NULL as name_ar'));
            })
            ->whereNull('branches.deleted_at')
            ->orderBy('branches.id')
            ->get()
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name_ar ?: ('#' . $row->id)])
            ->all();
    }

    public function nurseries(): array
    {
        if (!Schema::hasTable('nurseries')) {
            return [];
        }

        return DB::table('nurseries')
            ->select('nurseries.id')
            ->when(Schema::hasTable('nursery_translations'), function ($query) {
                $query->leftJoin('nursery_translations as nt', function ($join) {
                    $join->on('nt.nursery_id', '=', 'nurseries.id')->where('nt.locale', '=', 'ar');
                })->addSelect('nt.name as name_ar');
            })
            ->when(!Schema::hasTable('nursery_translations'), function ($query) {
                $query->addSelect(DB::raw('NULL as name_ar'));
            })
            ->whereNull('nurseries.deleted_at')
            ->orderBy('nurseries.id')
            ->get()
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name_ar ?: ('#' . $row->id)])
            ->all();
    }

    //==================================================================
    // 1. Overdue fees
    //==================================================================

    /**
     * @return array<string, mixed>
     */
    public function overdue(array $input): array
    {
        $filters = $this->filters($input);
        $today = Carbon::now()->startOfDay();

        if (!$this->isAvailable()) {
            return $this->emptyReport($filters, 'overdue');
        }

        $rows = $this->feeRows($filters, 'unpaid');

        $students = [];
        $documents = [];
        $total = 0.0;

        foreach ($rows as $row) {
            $dueDate = $row['payment_date'] ? Carbon::parse($row['payment_date'])->startOfDay() : null;

            if (!$dueDate || $dueDate->gte($today)) {
                continue;
            }

            $days = (int) $dueDate->diffInDays($today);
            $amount = round((float) $row['amount'], 3);
            $total += $amount;

            $key = (int) $row['student_id'];

            if (!isset($students[$key])) {
                $students[$key] = [
                    'student_id' => $key,
                    'student' => $row['student_name'] ?: ('#' . $key),
                    'parent' => $row['parent_name'] ?: '—',
                    'branch' => $row['branch_name'] ?: '—',
                    'amount' => 0.0,
                    'documents' => 0,
                    'oldest_date' => $dueDate->toDateString(),
                    'max_days' => $days,
                ];
            }

            $students[$key]['amount'] += $amount;
            $students[$key]['documents']++;

            if ($days > $students[$key]['max_days']) {
                $students[$key]['max_days'] = $days;
            }

            if ($dueDate->toDateString() < $students[$key]['oldest_date']) {
                $students[$key]['oldest_date'] = $dueDate->toDateString();
            }

            $documents[] = [
                'student_id' => $key,
                'student' => $row['student_name'] ?: ('#' . $key),
                'parent' => $row['parent_name'] ?: '—',
                'fee_name' => $row['fee_name'] ?: '—',
                'due_date' => $dueDate->toDateString(),
                'days' => $days,
                'days_label' => $this->daysLabel($days),
                'amount' => $amount,
                'status' => $this->statusLabel($row['payment_status']),
            ];
        }

        usort($documents, fn ($a, $b) => $b['days'] <=> $a['days']);
        $studentRows = array_values($students);
        usort($studentRows, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        $buckets = ['0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, 'over90' => 0.0];

        foreach ($documents as $document) {
            $days = $document['days'];

            if ($days <= 30) {
                $buckets['0-30'] += $document['amount'];
            } elseif ($days <= 60) {
                $buckets['31-60'] += $document['amount'];
            } elseif ($days <= 90) {
                $buckets['61-90'] += $document['amount'];
            } else {
                $buckets['over90'] += $document['amount'];
            }
        }

        return [
            'report' => 'overdue',
            'title' => __('Student overdue fees'),
            'filters' => $filters,
            'as_of' => $today->toDateString(),
            'students' => $studentRows,
            'documents' => $documents,
            'total' => round($total, 3),
            'students_count' => count($studentRows),
            'buckets' => array_map(fn ($value) => round($value, 3), $buckets),
            'unavailable' => false,
        ];
    }

    //==================================================================
    // 2. Collections by fee type (daily and monthly)
    //==================================================================

    /**
     * @return array<string, mixed>
     */
    public function collectionsByFeeType(array $input): array
    {
        $filters = $this->filters($input);

        if (!$this->isAvailable()) {
            return $this->emptyReport($filters, 'collections-by-fee');
        }

        $rows = $this->feeRows($filters, 'paid');

        $byType = [];
        $byDay = [];
        $byMonth = [];
        $total = 0.0;

        foreach ($rows as $row) {
            $amount = round((float) $row['amount'], 3);
            $date = $row['payment_date'] ? Carbon::parse($row['payment_date']) : null;
            $type = $row['fee_name'] ?: __('Unclassified fee');

            if (!isset($byType[$type])) {
                $byType[$type] = ['fee_name' => $type, 'count' => 0, 'amount' => 0.0];
            }

            $byType[$type]['count']++;
            $byType[$type]['amount'] += $amount;
            $total += $amount;

            if ($date) {
                $day = $date->toDateString();
                $month = $date->format('Y-m');

                $byDay[$day] = ($byDay[$day] ?? 0) + $amount;
                $byMonth[$month] = ($byMonth[$month] ?? 0) + $amount;
            }
        }

        $typeRows = array_values($byType);
        usort($typeRows, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        ksort($byDay);
        ksort($byMonth);

        return [
            'report' => 'collections-by-fee',
            'title' => __('Collections by fee type'),
            'filters' => $filters,
            'types' => array_map(fn ($row) => array_merge($row, ['amount' => round($row['amount'], 3)]), $typeRows),
            'days' => array_map(fn ($date, $amount) => ['date' => $date, 'amount' => round($amount, 3)], array_keys($byDay), $byDay),
            'months' => array_map(fn ($month, $amount) => ['month' => $month, 'amount' => round($amount, 3)], array_keys($byMonth), $byMonth),
            'total' => round($total, 3),
            'payments_count' => count($rows),
            'unavailable' => false,
        ];
    }

    //==================================================================
    // 3. Student and parent balances
    //==================================================================

    /**
     * @return array<string, mixed>
     */
    public function balances(array $input): array
    {
        $filters = $this->filters($input);

        if (!$this->isAvailable()) {
            return $this->emptyReport($filters, 'balances');
        }

        $rows = $this->feeRows($filters, 'all');

        $students = [];

        foreach ($rows as $row) {
            $studentId = (int) $row['student_id'];

            if (!isset($students[$studentId])) {
                $students[$studentId] = [
                    'student_id' => $studentId,
                    'student' => $row['student_name'] ?: ('#' . $studentId),
                    'parent_id' => $row['parent_id'] ? (int) $row['parent_id'] : null,
                    'parent' => $row['parent_name'] ?: '—',
                    'branch' => $row['branch_name'] ?: '—',
                    'expected' => 0.0,
                    'paid' => 0.0,
                    'remaining' => 0.0,
                ];
            }

            // The expected amount of a student semester fee is the fee times the
            // months it covers; it is counted once per fee, not once per payment.
            $students[$studentId]['expected'] += $row['expected_amount'] !== null
                ? (float) $row['expected_amount']
                : 0.0;

            if ($row['is_paid'] && !$row['is_cancelled'] && !$row['is_refunded']) {
                $students[$studentId]['paid'] += (float) $row['amount'];
            }
        }

        // expected must not be summed per payment row: recompute from the fees.
        $students = $this->recalculateExpected($students, $filters);

        $parents = [];

        foreach ($students as $id => $student) {
            $student['expected'] = round($student['expected'], 3);
            $student['paid'] = round($student['paid'], 3);
            $student['remaining'] = round($student['expected'] - $student['paid'], 3);
            $students[$id] = $student;

            $parentKey = $student['parent_id'] ?: 0;

            if (!isset($parents[$parentKey])) {
                $parents[$parentKey] = [
                    'parent_id' => $student['parent_id'],
                    'parent' => $student['parent'],
                    'students' => 0,
                    'expected' => 0.0,
                    'paid' => 0.0,
                    'remaining' => 0.0,
                ];
            }

            $parents[$parentKey]['students']++;
            $parents[$parentKey]['expected'] += $student['expected'];
            $parents[$parentKey]['paid'] += $student['paid'];
            $parents[$parentKey]['remaining'] += $student['remaining'];
        }

        $studentRows = array_values($students);
        usort($studentRows, fn ($a, $b) => $b['remaining'] <=> $a['remaining']);

        $parentRows = array_values($parents);
        usort($parentRows, fn ($a, $b) => $b['remaining'] <=> $a['remaining']);

        foreach ($parentRows as $index => $parent) {
            $parentRows[$index]['expected'] = round($parent['expected'], 3);
            $parentRows[$index]['paid'] = round($parent['paid'], 3);
            $parentRows[$index]['remaining'] = round($parent['remaining'], 3);
        }

        return [
            'report' => 'balances',
            'title' => __('Student and parent balances'),
            'filters' => $filters,
            'students' => $studentRows,
            'parents' => $parentRows,
            'expected_total' => round(array_sum(array_column($studentRows, 'expected')), 3),
            'paid_total' => round(array_sum(array_column($studentRows, 'paid')), 3),
            'remaining_total' => round(array_sum(array_column($studentRows, 'remaining')), 3),
            'unavailable' => false,
        ];
    }

    //==================================================================
    // 3b. Students Trial Balance (ميزان الطلاب)
    //==================================================================

    /**
     * @return array<string, mixed>
     */
    public function trialBalance(array $input): array
    {
        $from = !empty($input['from_date']) ? Carbon::parse($input['from_date']) : Carbon::now()->startOfYear();
        $to   = !empty($input['to_date']) ? Carbon::parse($input['to_date']) : Carbon::now();

        $filters = [
            'from_date'      => $from->toDateString(),
            'to_date'        => $to->toDateString(),
            'branch_id'      => !empty($input['branch_id']) ? (int) $input['branch_id'] : null,
            'nursery_id'     => !empty($input['nursery_id']) ? (int) $input['nursery_id'] : null,
            'student_id'     => !empty($input['student_id']) ? (int) $input['student_id'] : null,
            'balance_filter' => $input['balance_filter'] ?? 'active', // active | with_balance | all
            'source'         => $input['source'] ?? 'gl', // gl | fees
        ];

        // Resolve Student AR GL Control Account(s) (1113111001)
        $arAccountIds = DB::table('accounting_posting_rules')
            ->whereIn('rule_key', ['student_fee_full', 'student_fee_installment', 'student_invoice', 'student_billing'])
            ->whereNotNull('debit_account_id')
            ->pluck('debit_account_id')
            ->unique()
            ->values()
            ->all();

        if (empty($arAccountIds) && Schema::hasTable('accounts')) {
            $arAccountIds = DB::table('accounts')
                ->where('code', '1113111001')
                ->pluck('id')
                ->all();
        }

        $glAccountCodes = empty($arAccountIds)
            ? []
            : DB::table('accounts')->whereIn('id', $arAccountIds)->pluck('code')->all();

        $glNet = 0.0;
        if (!empty($arAccountIds) && Schema::hasTable('journal_entry_lines')) {
            $glRow = DB::table('journal_entry_lines as jel')
                ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
                ->whereIn('jel.account_id', $arAccountIds)
                ->whereNull('je.deleted_at')
                ->where('je.status', 'posted')
                ->where('je.entry_date', '<=', $filters['to_date'])
                ->selectRaw('COALESCE(SUM(jel.debit - jel.credit), 0) as net_debit')
                ->first();
            $glNet = round((float) ($glRow->net_debit ?? 0.0), 2);
        }

        // Mode B: Directly from GL Student AR Account (1113111001) by partner_name / partner_id
        if ($filters['source'] === 'gl') {
            $lines = empty($arAccountIds)
                ? collect()
                : DB::table('journal_entry_lines as jel')
                    ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
                    ->whereIn('jel.account_id', $arAccountIds)
                    ->whereNull('je.deleted_at')
                    ->where('je.status', 'posted')
                    ->where('je.entry_date', '<=', $filters['to_date'])
                    ->select(['jel.partner_id', 'jel.partner_name', 'jel.debit', 'jel.credit', 'je.entry_date'])
                    ->get();

            $buckets = [];
            foreach ($lines as $line) {
                $rawName = trim((string) ($line->partner_name ?? ''));
                $key     = $rawName !== '' ? mb_strtolower($rawName) : ('id:' . ($line->partner_id ?? 'unassigned'));

                if (!isset($buckets[$key])) {
                    $codeVal = $rawName !== '' ? $rawName : '—';
                    $nameVal = $rawName !== '' ? $rawName : __('غير محدد');
                    if (preg_match('/^(S\d+)\s*-\s*(.+)$/u', $rawName, $m)) {
                        $codeVal = trim($m[1]);
                        $nameVal = trim($m[2]);
                    }

                    $buckets[$key] = [
                        'student_id'      => $line->partner_id ? (int) $line->partner_id : null,
                        'code'            => $codeVal,
                        'student'         => $nameVal,
                        'parent'          => '—',
                        'branch'          => '—',
                        'is_deleted'      => false,
                        'documents_count' => 0,
                        'opening_debit'   => 0.0,
                        'opening_credit'  => 0.0,
                        'period_debit'    => 0.0,
                        'period_credit'   => 0.0,
                    ];
                }

                $entryDate = (string) $line->entry_date;
                if ($entryDate < $filters['from_date']) {
                    $buckets[$key]['opening_debit']  += (float) $line->debit;
                    $buckets[$key]['opening_credit'] += (float) $line->credit;
                } else {
                    $buckets[$key]['period_debit']  += (float) $line->debit;
                    $buckets[$key]['period_credit'] += (float) $line->credit;
                    $buckets[$key]['documents_count']++;
                }
            }

            $rows = [];
            foreach ($buckets as $b) {
                $openingNet    = round($b['opening_debit'] - $b['opening_credit'], 2);
                $openingDebit  = $openingNet > 0 ? $openingNet : 0.0;
                $openingCredit = $openingNet < 0 ? abs($openingNet) : 0.0;
                $periodDebit   = round($b['period_debit'], 2);
                $periodCredit  = round($b['period_credit'], 2);
                $closingNet    = round($openingNet + $periodDebit - $periodCredit, 2);
                $closingDebit  = $closingNet > 0 ? $closingNet : 0.0;
                $closingCredit = $closingNet < 0 ? abs($closingNet) : 0.0;

                $hasActivity = ($openingDebit > 0 || $openingCredit > 0 || $periodDebit > 0 || $periodCredit > 0 || $closingDebit > 0 || $closingCredit > 0);
                $hasBalance  = ($closingDebit > 0 || $closingCredit > 0);

                if ($filters['balance_filter'] === 'active' && !$hasActivity) {
                    continue;
                }
                if ($filters['balance_filter'] === 'with_balance' && !$hasBalance) {
                    continue;
                }

                $rows[] = [
                    'student_id'      => $b['student_id'],
                    'code'            => $b['code'],
                    'student'         => $b['student'],
                    'parent'          => $b['parent'],
                    'branch'          => $b['branch'],
                    'is_deleted'      => false,
                    'documents_count' => $b['documents_count'],
                    'opening_debit'   => $openingDebit,
                    'opening_credit'  => $openingCredit,
                    'period_debit'    => $periodDebit,
                    'period_credit'   => $periodCredit,
                    'closing_debit'   => $closingDebit,
                    'closing_credit'  => $closingCredit,
                    'net_balance'     => $closingNet,
                ];
            }

            usort($rows, fn ($a, $b) => $b['net_balance'] <=> $a['net_balance']);

            $summary = [
                'students_count'  => count($rows),
                'documents_count' => (int) array_sum(array_column($rows, 'documents_count')),
                'opening_debit'   => round(array_sum(array_column($rows, 'opening_debit')), 2),
                'opening_credit'  => round(array_sum(array_column($rows, 'opening_credit')), 2),
                'period_debit'    => round(array_sum(array_column($rows, 'period_debit')), 2),
                'period_credit'   => round(array_sum(array_column($rows, 'period_credit')), 2),
                'closing_debit'   => round(array_sum(array_column($rows, 'closing_debit')), 2),
                'closing_credit'  => round(array_sum(array_column($rows, 'closing_credit')), 2),
                'net_receivable'  => round(array_sum(array_column($rows, 'closing_debit')) - array_sum(array_column($rows, 'closing_credit')), 2),
            ];

            $diff = round($summary['net_receivable'] - $glNet, 2);
            $isReconciled = abs($diff) <= 0.05;
            if ($isReconciled) {
                $diff = 0.0;
            }

            return [
                'report'         => 'students_trial_balance',
                'title'          => __('ميزان الطلاب'),
                'filters'        => $filters,
                'rows'           => $rows,
                'summary'        => $summary,
                'reconciliation' => [
                    'account_codes' => $glAccountCodes,
                    'subledger_net' => $summary['net_receivable'],
                    'gl_net'        => $glNet,
                    'difference'    => $diff,
                    'is_reconciled' => $isReconciled,
                ],
                'unavailable' => false,
            ];
        }

        if (!$this->isAvailable()) {
            return array_merge($this->emptyReport($filters, 'students_trial_balance'), [
                'rows' => [],
                'summary' => [
                    'students_count' => 0,
                    'documents_count' => 0,
                    'opening_debit' => 0.0,
                    'opening_credit' => 0.0,
                    'period_debit' => 0.0,
                    'period_credit' => 0.0,
                    'closing_debit' => 0.0,
                    'closing_credit' => 0.0,
                    'net_receivable' => 0.0,
                ],
                'reconciliation' => [
                    'account_codes' => $glAccountCodes,
                    'subledger_net' => 0.0,
                    'gl_net'        => $glNet,
                    'difference'    => round(0.0 - $glNet, 2),
                    'is_reconciled' => false,
                ],
            ]);
        }

        $feeRows = $this->feeRows($filters, 'all');

        $buckets = [];
        foreach ($feeRows as $row) {
            $studentId = (int) ($row['student_id'] ?? 0);
            if ($studentId <= 0) {
                continue;
            }

            $effDate = !empty($row['payment_date'])
                ? Carbon::parse($row['payment_date'])->toDateString()
                : $filters['from_date'];

            if ($effDate > $filters['to_date']) {
                continue;
            }

            if (!isset($buckets[$studentId])) {
                $buckets[$studentId] = [
                    'student_id'      => $studentId,
                    'code'            => '#' . $studentId,
                    'student'         => $row['student_name'] ?: ('#' . $studentId),
                    'parent'          => $row['parent_name'] ?: '—',
                    'branch'          => $row['branch_name'] ?: '—',
                    'is_deleted'      => !empty($row['student_deleted_at']),
                    'documents_count' => 0,
                    'opening_debit'   => 0.0,
                    'opening_credit'  => 0.0,
                    'period_debit'    => 0.0,
                    'period_credit'   => 0.0,
                ];
            }

            $amount = (float) ($row['amount'] ?? 0.0);
            $isPaid = !empty($row['is_paid']) && empty($row['is_cancelled']) && empty($row['is_refunded']);

            if ($effDate < $filters['from_date']) {
                $buckets[$studentId]['opening_debit'] += $amount;
                if ($isPaid) {
                    $buckets[$studentId]['opening_credit'] += $amount;
                }
            } else {
                $buckets[$studentId]['period_debit'] += $amount;
                if ($isPaid) {
                    $buckets[$studentId]['period_credit'] += $amount;
                }
                $buckets[$studentId]['documents_count']++;
            }
        }

        $rows = [];
        foreach ($buckets as $b) {
            $openingNet    = round($b['opening_debit'] - $b['opening_credit'], 2);
            $openingDebit  = $openingNet > 0 ? $openingNet : 0.0;
            $openingCredit = $openingNet < 0 ? abs($openingNet) : 0.0;

            $periodDebit   = round($b['period_debit'], 2);
            $periodCredit  = round($b['period_credit'], 2);

            $closingNet    = round($openingNet + $periodDebit - $periodCredit, 2);
            $closingDebit  = $closingNet > 0 ? $closingNet : 0.0;
            $closingCredit = $closingNet < 0 ? abs($closingNet) : 0.0;

            $hasActivity = ($openingDebit > 0 || $openingCredit > 0 || $periodDebit > 0 || $periodCredit > 0 || $closingDebit > 0 || $closingCredit > 0);
            $hasBalance  = ($closingDebit > 0 || $closingCredit > 0);

            if ($filters['balance_filter'] === 'active' && !$hasActivity) {
                continue;
            }
            if ($filters['balance_filter'] === 'with_balance' && !$hasBalance) {
                continue;
            }

            $rows[] = [
                'student_id'      => $b['student_id'],
                'code'            => $b['code'],
                'student'         => $b['student'],
                'parent'          => $b['parent'],
                'branch'          => $b['branch'],
                'is_deleted'      => $b['is_deleted'],
                'documents_count' => $b['documents_count'],
                'opening_debit'   => $openingDebit,
                'opening_credit'  => $openingCredit,
                'period_debit'    => $periodDebit,
                'period_credit'   => $periodCredit,
                'closing_debit'   => $closingDebit,
                'closing_credit'  => $closingCredit,
                'net_balance'     => $closingNet,
            ];
        }

        usort($rows, fn ($a, $b) => $b['net_balance'] <=> $a['net_balance']);

        $summary = [
            'students_count'  => count($rows),
            'documents_count' => (int) array_sum(array_column($rows, 'documents_count')),
            'opening_debit'   => round(array_sum(array_column($rows, 'opening_debit')), 2),
            'opening_credit'  => round(array_sum(array_column($rows, 'opening_credit')), 2),
            'period_debit'    => round(array_sum(array_column($rows, 'period_debit')), 2),
            'period_credit'   => round(array_sum(array_column($rows, 'period_credit')), 2),
            'closing_debit'   => round(array_sum(array_column($rows, 'closing_debit')), 2),
            'closing_credit'  => round(array_sum(array_column($rows, 'closing_credit')), 2),
            'net_receivable'  => round(array_sum(array_column($rows, 'closing_debit')) - array_sum(array_column($rows, 'closing_credit')), 2),
        ];

        $diff = round($summary['net_receivable'] - $glNet, 2);
        $isReconciled = abs($diff) <= 0.02;
        if ($isReconciled) {
            $diff = 0.0;
        }

        return [
            'report'         => 'students_trial_balance',
            'title'          => __('ميزان الطلاب'),
            'filters'        => $filters,
            'rows'           => $rows,
            'summary'        => $summary,
            'reconciliation' => [
                'account_codes' => $glAccountCodes,
                'subledger_net' => $summary['net_receivable'],
                'gl_net'        => $glNet,
                'difference'    => $diff,
                'is_reconciled' => $isReconciled,
            ],
            'unavailable' => false,
        ];
    }

    //==================================================================
    // 4. Collections by payment method
    //==================================================================

    /**
     * @return array<string, mixed>
     */
    public function byPaymentMethod(array $input): array
    {
        $filters = $this->filters($input);

        if (!$this->isAvailable()) {
            return $this->emptyReport($filters, 'by-payment-method');
        }

        $rows = $this->feeRows($filters, 'paid');

        $methods = [];
        $placeholders = 0;

        foreach ($rows as $row) {
            $raw = strtolower(trim((string) $row['payment_method']));

            if (in_array($raw, self::PLACEHOLDER_METHODS, true)) {
                $label = self::NOT_SET;
                $placeholders++;
            } else {
                $label = $this->methodLabel($raw);
            }

            if (!isset($methods[$label])) {
                $methods[$label] = ['method' => $label, 'count' => 0, 'amount' => 0.0];
            }

            $methods[$label]['count']++;
            $methods[$label]['amount'] += (float) $row['amount'];
        }

        $methodRows = array_values($methods);
        usort($methodRows, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return [
            'report' => 'by-payment-method',
            'title' => __('Collections by payment method'),
            'filters' => $filters,
            'methods' => array_map(fn ($row) => array_merge($row, ['amount' => round($row['amount'], 3)]), $methodRows),
            'total' => round(array_sum(array_column($methodRows, 'amount')), 3),
            'payments_count' => count($rows),
            'placeholder_count' => $placeholders,
            'unavailable' => false,
        ];
    }

    //==================================================================
    // Shared plumbing
    //==================================================================

    /**
     * One read of the fee rows with everything the four reports need.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function feeRows(array $filters, string $mode): array
    {
        $query = DB::table('fee_payments as fp')
            ->select([
                'fp.id',
                'fp.amount',
                'fp.payment_date',
                'fp.payment_method',
                'fp.payment_status',
                'fp.is_paid',
                'fp.is_cancelled',
                'fp.is_refunded',
            ])
            ->whereNull('fp.deleted_at')
            ->where('fp.is_cancelled', 0)
            ->where('fp.is_refunded', 0);

        if ($mode === 'paid') {
            $query->where('fp.is_paid', 1)
                ->whereDate('fp.payment_date', '>=', $filters['from_date'])
                ->whereDate('fp.payment_date', '<=', $filters['to_date']);
        } elseif ($mode === 'unpaid') {
            $query->where('fp.is_paid', 0);
        }

        if (Schema::hasTable('student_semester_fees')) {
            $query->leftJoin('student_semester_fees as ssf', function ($join) {
                $join->on('ssf.id', '=', 'fp.student_semester_fee_id')->whereNull('ssf.deleted_at');
            })->addSelect('ssf.student_id', 'ssf.months_count', 'ssf.semester_fee_id');
        }

        if (Schema::hasTable('semester_fees')) {
            $query->leftJoin('semester_fees as sf', function ($join) {
                $join->on('sf.id', '=', 'ssf.semester_fee_id')->whereNull('sf.deleted_at');
            })->addSelect(DB::raw('sf.fee as fee_amount'), 'sf.branch_id as fee_branch_id', 'sf.nursery_id as fee_nursery_id');
        }

        if (Schema::hasTable('semester_fee_translations')) {
            $query->leftJoin('semester_fee_translations as sft', function ($join) {
                $join->on('sft.semester_fee_id', '=', 'sf.id')->where('sft.locale', '=', 'ar');
            })->addSelect('sft.title as fee_name');
        }

        if (Schema::hasTable('students')) {
            // Do not filter out soft-deleted students here so historical fees still resolve the student's real name & parent
            $query->leftJoin('students as st', 'st.id', '=', 'ssf.student_id')
                ->addSelect('st.parent_id', 'st.branch_id', 'st.nursery_id', 'st.deleted_at as student_deleted_at');
        }

        if (Schema::hasTable('student_translations')) {
            $query->leftJoin('student_translations as stt_ar', function ($join) {
                $join->on('stt_ar.student_id', '=', 'st.id')->where('stt_ar.locale', '=', 'ar');
            })->leftJoin('student_translations as stt_en', function ($join) {
                $join->on('stt_en.student_id', '=', 'st.id')->where('stt_en.locale', '=', 'en');
            })->addSelect(DB::raw('COALESCE(NULLIF(stt_ar.student_name, ""), stt_en.student_name) as student_name'));
        }

        if (Schema::hasTable('users')) {
            $query->leftJoin('users as pu', 'pu.id', '=', 'st.parent_id')
                ->addSelect('pu.name as parent_name');
        }

        if (Schema::hasTable('branches')) {
            $query->leftJoin('branches as br', 'br.id', '=', 'st.branch_id')
                ->addSelect('br.code as branch_code');
        }

        if ($filters['branch_id']) {
            $query->where('st.branch_id', $filters['branch_id']);
        }

        if ($filters['nursery_id']) {
            $query->where('st.nursery_id', $filters['nursery_id']);
        }

        if ($filters['student_id']) {
            $query->where('ssf.student_id', $filters['student_id']);
        }

        $query->orderBy('fp.payment_date')->orderBy('fp.id');

        return $query->get()->map(function ($row) {
            $row = (array) $row;
            $row['student_id'] = $row['student_id'] ?? null;
            $row['expected_amount'] = isset($row['fee_amount'])
                ? round((float) $row['fee_amount'] * max(1, (int) ($row['months_count'] ?? 1)), 3)
                : null;
            $row['branch_name'] = $row['branch_code'] ?? null;

            return $row;
        })->all();
    }

    /**
     * The expected amount belongs to the fee, not to each payment row.
     *
     * @param array<int, array<string, mixed>> $students
     * @return array<int, array<string, mixed>>
     */
    protected function recalculateExpected(array $students, array $filters): array
    {
        $query = DB::table('student_semester_fees as ssf')
            ->whereNull('ssf.deleted_at')
            ->join('semester_fees as sf', 'sf.id', '=', 'ssf.semester_fee_id')
            ->whereNull('sf.deleted_at')
            ->selectRaw('ssf.student_id, COALESCE(SUM(sf.fee * (CASE WHEN ssf.months_count > 1 THEN ssf.months_count ELSE 1 END)), 0) as expected')
            ->groupBy('ssf.student_id');

        if (Schema::hasTable('students')) {
            $query->join('students as st', 'st.id', '=', 'ssf.student_id')
                ->whereNull('st.deleted_at');

            if ($filters['branch_id']) {
                $query->where('st.branch_id', $filters['branch_id']);
            }

            if ($filters['nursery_id']) {
                $query->where('st.nursery_id', $filters['nursery_id']);
            }
        }

        if ($filters['student_id']) {
            $query->where('ssf.student_id', $filters['student_id']);
        }

        $expected = $query->pluck('expected', 'student_id');

        foreach ($students as $id => $student) {
            $students[$id]['expected'] = (float) ($expected[$id] ?? 0);
        }

        return $students;
    }

    protected function methodLabel(string $raw): string
    {
        return match ($raw) {
            'cash' => __('Cash'),
            'knet' => __('KNET'),
            'cheque', 'check' => __('Cheque'),
            'transfer', 'bank_transfer', 'bank transfer' => __('Bank transfer'),
            'gateway', 'online', 'card', 'credit_card' => __('Payment gateway'),
            default => ucfirst($raw),
        };
    }

    protected function statusLabel(?string $status): string
    {
        $raw = strtoupper(trim((string) $status));

        return match ($raw) {
            '' => '—',
            'PAID' => __('Paid'),
            'UNPAID' => __('Unpaid'),
            'PARTIAL', 'PARTIALLY_PAID' => __('Partially Paid'),
            'PENDING' => __('Pending'),
            default => (string) $status,
        };
    }

    protected function daysLabel(int $days): string
    {
        return __(':days days', ['days' => $days]);
    }

    protected function emptyReport(array $filters, string $report): array
    {
        return [
            'report' => $report,
            'title' => '',
            'filters' => $filters,
            'unavailable' => true,
            'students' => [],
            'documents' => [],
            'types' => [],
            'days' => [],
            'months' => [],
            'parents' => [],
            'methods' => [],
            'total' => 0.0,
            'expected_total' => 0.0,
            'paid_total' => 0.0,
            'remaining_total' => 0.0,
            'students_count' => 0,
            'payments_count' => 0,
            'placeholder_count' => 0,
            'buckets' => ['0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, 'over90' => 0.0],
            'as_of' => Carbon::now()->toDateString(),
            'schema' => $this->schemaStatus(),
        ];
    }

    public function withIndexChrome(array $data): array
    {
        $templates = PrintTemplate::where('is_active', true)->get();

        return array_merge($data, [
            'branches' => $this->branches(),
            'nurseries' => $this->nurseries(),
            'schema' => $this->schemaStatus(),
            'printTemplates' => $templates,
            'defaultTemplate' => $templates->where('is_default', true)->first()
                ?? $templates->where('code', 'general_report')->first()
                ?? $templates->first(),
            'globalSetting' => Setting::first(),
        ]);
    }

    public function withPrintChrome(array $data, ?int $templateId = null): array
    {
        $templates = PrintTemplate::where('is_active', true)->get();

        $template = $templateId ? $templates->where('id', $templateId)->first() : null;
        $template = $template
            ?? $templates->where('code', 'general_report')->first()
            ?? $templates->where('is_default', true)->first()
            ?? $templates->first();

        return array_merge($data, [
            'template' => $template,
            'globalSetting' => Setting::first(),
            'printedAt' => now(),
            'schema' => $this->schemaStatus(),
        ]);
    }
}
