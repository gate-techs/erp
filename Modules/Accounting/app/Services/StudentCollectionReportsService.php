<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Accounting\Repositories\Contracts\StudentLedgerRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;
use Modules\Accounting\Support\StudentFeeDocument;

/**
 * Student reports. All of them read the students' receivable account in the posted
 * entries, so they agree with the trial balance. Nothing is written here.
 */
class StudentCollectionReportsService
{
    /** Differences below this are rounding. */
    private const ROUNDING = 0.0005;

    //--------------------------------------------------
    public function __construct(
        protected StudentLedgerRepositoryInterface $ledger
    ) {}

    //--------------------------------------------------
    /**
     * Overdue fees as of to_date. The books hold no due date per installment, so the
     * days late count from the date the fee was entered.
     *
     * @return array<string, mixed>
     */
    public function overdue(array $input): array
    {
        $filters = $this->filters($input);
        $asOf = Carbon::parse($filters['to_date']);
        $totals = $this->ledger->totalsByStudent($filters);
        $people = $this->people($totals);

        $debtors = $totals
            ->filter(fn ($row) => $row->opening_debit + $row->period_debit - $row->opening_credit - $row->period_credit >= self::ROUNDING)
            ->pluck('partner_name')
            ->filter()
            ->all();

        $students = [];
        $documents = [];

        foreach ($this->ledger->movementsOf($debtors, $filters)->groupBy('partner_name') as $name => $movements) {
            $overdue = array_filter($this->openDocuments($movements), fn (array $document) => $document['date'] < $filters['to_date']);

            if (! $overdue) {
                continue;
            }

            $person = $people[$name];
            $dates = array_column($overdue, 'date');

            $students[] = [
                ...$person,
                'documents' => count($overdue),
                'oldest_date' => min($dates),
                'max_days' => (int) Carbon::parse(min($dates))->diffInDays($asOf),
                'amount' => round(array_sum(array_column($overdue, 'amount')), 3),
            ];

            foreach ($overdue as $document) {
                $documents[] = [
                    ...$person,
                    'document' => $document['reference'],
                    'fee_name' => StudentFeeDocument::type($document['reference']),
                    'due_date' => $document['date'],
                    'days' => (int) Carbon::parse($document['date'])->diffInDays($asOf),
                    'amount' => round($document['amount'], 3),
                ];
            }
        }

        return [
            'filters' => $filters,
            'as_of' => $filters['to_date'],
            'students' => collect($students)->sortByDesc('amount')->values()->all(),
            'documents' => collect($documents)->sortByDesc('days')->values()->all(),
            'students_count' => count($students),
            'total' => round(array_sum(array_column($students, 'amount')), 3),
            'buckets' => $this->lateBuckets($documents),
        ];
    }

    //--------------------------------------------------
    /**
     * Money collected in the period, by the type of the fee it paid.
     *
     * @return array<string, mixed>
     */
    public function collectionsByFeeType(array $input): array
    {
        $filters = $this->filters($input);
        [$collections, $settlements] = $this->collections($filters);

        $sumBy = fn (string $label, callable $key) => $collections
            ->groupBy($key)
            ->map(fn (Collection $lines, string $value) => [$label => $value, ...$this->countAndAmount($lines)])
            ->values();

        return [
            'filters' => $filters,
            'types' => $sumBy('fee_name', fn ($line) => StudentFeeDocument::type($this->paidDocument($line)))->sortByDesc('amount')->values()->all(),
            'days' => $sumBy('date', fn ($line) => $line->entry_date)->all(),
            'months' => $sumBy('month', fn ($line) => substr($line->entry_date, 0, 7))->all(),
            'total' => $this->amount($collections),
            'payments_count' => $this->count($collections),
            'settlements_total' => $this->amount($settlements),
        ];
    }

    //--------------------------------------------------
    /**
     * Money collected in the period, by the account it went to. What settled a student's
     * balance without money is listed apart.
     *
     * @return array<string, mixed>
     */
    public function byPaymentMethod(array $input): array
    {
        $filters = $this->filters($input);
        [$collections, $settlements] = $this->collections($filters);
        $names = $this->ledger->accountNames($collections->concat($settlements)->pluck('counter_account_id')->filter()->unique()->all());

        $byAccount = fn (Collection $lines) => $lines
            ->groupBy(fn ($line) => $names[$line->counter_account_id] ?? __('Not set'))
            ->map(fn (Collection $group, string $name) => ['method' => $name, 'account_id' => $group->first()->counter_account_id, ...$this->countAndAmount($group)])
            ->sortByDesc('amount')
            ->values()
            ->all();

        return [
            'filters' => $filters,
            'methods' => $byAccount($collections),
            'total' => $this->amount($collections),
            'payments_count' => $this->count($collections),
            'settlements' => $byAccount($settlements),
            'settlements_total' => $this->amount($settlements),
            'settlements_count' => $this->count($settlements),
        ];
    }

    //--------------------------------------------------
    /**
     * Fees, payments and balance of each student up to to_date, then of each parent.
     *
     * @return array<string, mixed>
     */
    public function balances(array $input): array
    {
        $filters = [...$this->filters($input), 'balance_filter' => $input['balance_filter'] ?? 'with_balance'];
        $totals = $this->ledger->totalsByStudent($filters);
        $people = $this->people($totals);

        $students = $totals
            ->map(function ($row) use ($people) {
                $expected = round($row->opening_debit + $row->period_debit, 3);
                $paid = round($row->opening_credit + $row->period_credit, 3);

                return [
                    ...$people[(string) $row->partner_name],
                    'expected' => $expected,
                    'paid' => $paid,
                    'remaining' => round($expected - $paid, 3),
                ];
            })
            ->when($filters['balance_filter'] === 'with_balance', fn ($rows) => $rows->filter(fn (array $row) => abs($row['remaining']) >= self::ROUNDING))
            ->sortByDesc('remaining')
            ->values();

        $sums = fn (Collection $rows) => [
            'expected' => round($rows->sum('expected'), 3),
            'paid' => round($rows->sum('paid'), 3),
            'remaining' => round($rows->sum('remaining'), 3),
        ];

        $parents = $students
            ->groupBy(fn (array $row) => (int) $row['parent_id'])
            ->map(fn (Collection $children, int $parentId) => [
                'parent' => $parentId ? $children->first()['parent'] : __('Without a registered parent'),
                'students' => $children->count(),
                ...$sums($children),
            ])
            ->sortByDesc('remaining')
            ->values();

        $total = $sums($students);

        return [
            'filters' => $filters,
            'students' => $students->all(),
            'parents' => $parents->all(),
            'expected_total' => $total['expected'],
            'paid_total' => $total['paid'],
            'remaining_total' => $total['remaining'],
        ];
    }

    //--------------------------------------------------
    /**
     * Students trial balance (ميزان الطلاب).
     *
     * @return array<string, mixed>
     */
    public function trialBalance(array $input): array
    {
        $filters = [
            ...$this->filters($input, Carbon::now()->startOfYear()),
            'balance_filter' => $input['balance_filter'] ?? 'active', // active | with_balance | all
        ];

        $totals = $this->ledger->totalsByStudent($filters);
        $people = $this->people($totals);

        $rows = $totals
            ->map(fn ($row) => [...$people[(string) $row->partner_name], ...$this->trialBalanceAmounts($row)])
            ->filter(fn (array $row) => match ($filters['balance_filter']) {
                'with_balance' => $row['net_balance'] != 0,
                'all' => true,
                default => $row['documents_count'] > 0 || $row['opening_debit'] > 0 || $row['opening_credit'] > 0,
            })
            ->sortByDesc('net_balance')
            ->values();

        $summary = ['students_count' => $rows->count(), 'documents_count' => $rows->sum('documents_count')];
        foreach (['opening_debit', 'opening_credit', 'period_debit', 'period_credit', 'closing_debit', 'closing_credit'] as $column) {
            $summary[$column] = round($rows->sum($column), 3);
        }
        $summary['net_receivable'] = round($summary['closing_debit'] - $summary['closing_credit'], 3);

        $ledgerNet = $this->ledger->netBalance($filters);
        $difference = round($summary['net_receivable'] - $ledgerNet, 3);

        return [
            'filters' => $filters,
            'rows' => $rows->all(),
            'summary' => $summary,
            'reconciliation' => [
                'account_codes' => $this->ledger->accountCodes($filters),
                'gl_net' => $ledgerNet,
                'difference' => $difference,
                // Each student is rounded on their own, so the sum can be a few fils away
                'is_reconciled' => abs($difference) <= 0.05,
            ],
        ];
    }

    //--------------------------------------------------
    protected function filters(array $input, ?Carbon $defaultFrom = null): array
    {
        $from = ! empty($input['from_date']) ? Carbon::parse($input['from_date']) : ($defaultFrom ?? Carbon::now()->startOfMonth());
        $to = ! empty($input['to_date']) ? Carbon::parse($input['to_date']) : Carbon::now();

        return [
            'from_date' => $from->toDateString(),
            'to_date' => $to->toDateString(),
            'entity_id' => ! empty($input['entity_id']) ? (int) $input['entity_id'] : null,
            'cost_center_id' => ! empty($input['cost_center_id']) ? (int) $input['cost_center_id'] : null,
            'student' => trim((string) ($input['student'] ?? '')) ?: null,
        ];
    }

    //--------------------------------------------------
    /**
     * Code, name, parent and cost center of each student, by the code the books know them by.
     *
     * @return array<string, array{party: string, code: string, student: string, parent_id: ?int, parent: string, cost_center: string}>
     */
    protected function people(Collection $totals): array
    {
        $students = $this->ledger->students($totals->pluck('partner_name')->filter()->all());
        $costCenters = $this->ledger->costCenterNames($totals->pluck('cost_center_id')->filter()->unique()->all());

        return $totals->mapWithKeys(function ($row) use ($students, $costCenters) {
            $name = (string) $row->partner_name;
            $student = $students->get($name);

            return [$name => [
                'party' => LedgerParty::key($name === '' ? null : LedgerParty::STUDENT, $name),
                'code' => LedgerParty::isStudentCode($name) ? $name : '',
                'student' => $student?->name ?? ($name ?: __('Not set')),
                'parent_id' => $student?->parent_id,
                'parent' => $student?->parent ?: '—',
                'cost_center' => $costCenters->get($row->cost_center_id, '—'),
            ]];
        })->all();
    }

    //--------------------------------------------------
    /**
     * What a student still owes, document by document. A payment settles the document it
     * names; what names none, or is more than its document, settles the oldest first.
     *
     * @return array<int, array{reference: string, date: string, amount: float}>
     */
    protected function openDocuments(Collection $movements): array
    {
        $documents = [];

        foreach ($movements as $line) {
            if ($line->debit > 0) {
                $reference = $line->reference ?: $line->entry_number;
                $documents[$reference] ??= ['reference' => $reference, 'date' => $line->entry_date, 'amount' => 0.0];
                $documents[$reference]['amount'] += (float) $line->debit;
            }
        }

        $unallocated = 0.0;

        foreach ($movements as $line) {
            $credit = (float) $line->credit;
            $document = $this->paidDocument($line) ?? $line->reference;

            if ($credit > 0 && isset($documents[$document])) {
                $settled = min($credit, $documents[$document]['amount']);
                $documents[$document]['amount'] -= $settled;
                $credit -= $settled;
            }

            $unallocated += $credit;
        }

        foreach ($documents as &$document) {
            $settled = min($unallocated, $document['amount']);
            $document['amount'] -= $settled;
            $unallocated -= $settled;
        }
        unset($document);

        return array_values(array_filter($documents, fn (array $document) => $document['amount'] >= self::ROUNDING));
    }

    //--------------------------------------------------
    /**
     * The period's credits: money collected, then settlements without money.
     *
     * @return array{0: Collection, 1: Collection}
     */
    protected function collections(array $filters): array
    {
        $moneyPrefixes = config('accounting.student_collections.money_prefixes');

        return $this->ledger->creditsWithCounterAccount($filters)
            ->partition(fn ($line) => Str::startsWith((string) $line->counter_code, $moneyPrefixes))
            ->all();
    }

    //--------------------------------------------------
    protected function paidDocument(object $line): ?string
    {
        return StudentFeeDocument::paidBy($line->description) ?? StudentFeeDocument::paidBy($line->narration);
    }

    //--------------------------------------------------
    /**
     * @return array{count: int, amount: float}
     */
    protected function countAndAmount(Collection $lines): array
    {
        return ['count' => $this->count($lines), 'amount' => $this->amount($lines)];
    }

    //--------------------------------------------------
    protected function count(Collection $lines): int
    {
        return $lines->unique('journal_entry_id')->count();
    }

    //--------------------------------------------------
    protected function amount(Collection $lines): float
    {
        return round($lines->sum(fn ($line) => (float) $line->credit), 3);
    }

    //--------------------------------------------------
    /**
     * @return array<string, float>
     */
    protected function lateBuckets(array $documents): array
    {
        $buckets = ['0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, 'over90' => 0.0];

        foreach ($documents as $document) {
            $bucket = match (true) {
                $document['days'] <= 30 => '0-30',
                $document['days'] <= 60 => '31-60',
                $document['days'] <= 90 => '61-90',
                default => 'over90',
            };
            $buckets[$bucket] += $document['amount'];
        }

        return array_map(fn (float $amount) => round($amount, 3), $buckets);
    }

    //--------------------------------------------------
    /**
     * @return array<string, float|int>
     */
    protected function trialBalanceAmounts(object $row): array
    {
        $opening = round($row->opening_debit - $row->opening_credit, 3);
        $closing = round($opening + $row->period_debit - $row->period_credit, 3);

        return [
            'documents_count' => (int) $row->period_lines,
            'opening_debit' => max($opening, 0.0),
            'opening_credit' => max(-$opening, 0.0),
            'period_debit' => round($row->period_debit, 3),
            'period_credit' => round($row->period_credit, 3),
            'closing_debit' => max($closing, 0.0),
            'closing_credit' => max(-$closing, 0.0),
            'net_balance' => $closing,
        ];
    }
}
