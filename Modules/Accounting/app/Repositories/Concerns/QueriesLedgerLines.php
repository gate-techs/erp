<?php

namespace Modules\Accounting\Repositories\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\JournalEntryLine;
use Modules\Accounting\Support\LedgerParty;

/**
 * Lines of the ledger, by the filters every ledger report shares.
 */
trait QueriesLedgerLines
{
    use ReadsStudentCodes, SearchesByWords;

    /** A search lists this many lines at most. */
    private int $searchLimit = 1000;

    //--------------------------------------------------
    /**
     * Journal entry lines matching every filter except the dates and the search.
     */
    private function ledgerLines(array $filters): Builder
    {
        return $this->applyLedgerFilters(
            DB::table('journal_entry_lines')
                ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
                ->whereNull('journal_entries.deleted_at'),
            $filters
        );
    }

    //--------------------------------------------------
    /**
     * Every filter except the dates and the search, on lines joined to their entries.
     * "account_ids" is a set of accounts already chosen, and "account_id" one account
     * with everything below it.
     */
    private function applyLedgerFilters($lines, array $filters)
    {
        $status = $filters['status'] ?? JournalEntryStatus::POSTED->value;

        return $lines
            ->when($status !== 'all', fn ($q) => $q->where('journal_entries.status', $status))
            ->when(isset($filters['account_ids']), fn ($q) => $q->whereIn('journal_entry_lines.account_id', $filters['account_ids']))
            ->when(!empty($filters['account_id']), fn ($q) => $q->whereIn('journal_entry_lines.account_id', $this->accountWithChildren((int) $filters['account_id'])))
            ->when(!empty($filters['entry_id']), fn ($q) => $q->where('journal_entries.id', (int) $filters['entry_id']))
            ->when(!empty($filters['journal_id']), fn ($q) => $q->where('journal_entries.journal_id', (int) $filters['journal_id']))
            ->when(!empty($filters['cost_center_id']), fn ($q) => $filters['cost_center_id'] === 'none'
                ? $q->whereNull('journal_entry_lines.cost_center_id')
                : $q->where('journal_entry_lines.cost_center_id', (int) $filters['cost_center_id']))
            ->when(!empty($filters['party_type']), fn ($q) => $q->whereRaw($this->partyType() . ' = ?', [$filters['party_type']]))
            ->when(!empty($filters['party']), fn ($q) => $this->whereParty($q, $filters['party']));
    }

    //--------------------------------------------------
    /**
     * The account and every account below it.
     *
     * @return int[]
     */
    private function accountWithChildren(int $accountId): array
    {
        return once(function () use ($accountId) {
            $ids = $level = [$accountId];

            while ($level = Account::query()->whereIn('parent_id', $level)->whereNotIn('id', $ids)->pluck('id')->all()) {
                array_push($ids, ...$level);
            }

            return $ids;
        });
    }

    //--------------------------------------------------
    /**
     * SQL of the type of the party of a line. The entries of the old books hold only its name: the
     * code of a student, or on the accounts of the suppliers the name of the supplier.
     */
    private function partyType(): string
    {
        return once(function () {
            $is = fn (string $type) => 'journal_entry_lines.partner_type = ' . DB::getPdo()->quote(LedgerParty::PARTNER_TYPES[$type]);
            $payables = Account::query()
                ->where(function ($query) {
                    foreach (config('accounting.aging.payable_prefixes') as $prefix) {
                        $query->orWhere('code', 'like', $prefix . '%');
                    }
                })
                ->pluck('id')
                ->implode(',') ?: '0';

            return "(CASE
                WHEN COALESCE(journal_entry_lines.partner_type, journal_entry_lines.partner_name) IS NULL THEN NULL
                WHEN {$is(LedgerParty::STUDENT)} OR journal_entry_lines.partner_name REGEXP '^S[0-9]+$' THEN 'student'
                WHEN {$is(LedgerParty::SUPPLIER)} THEN 'supplier'
                WHEN {$is(LedgerParty::EMPLOYEE)} THEN 'employee'
                WHEN journal_entry_lines.partner_type IS NULL AND journal_entry_lines.account_id IN ({$payables}) THEN 'supplier'
                ELSE 'customer'
            END)";
        });
    }

    //--------------------------------------------------
    private function whereParty($query, string $key)
    {
        if ($key === LedgerParty::NONE) {
            return $query->whereRaw($this->partyType() . ' IS NULL');
        }

        $party = LedgerParty::parse($key);

        if (!$party) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereRaw($this->partyType() . ' = ?', [$party['type']])
            ->when($party['id'] === null, fn ($q) => $q->where('journal_entry_lines.partner_name', $party['name']))
            ->when($party['id'] !== null, fn ($q) => $q->where(fn ($either) => $either
                ->where(fn ($line) => $line
                    ->where('journal_entry_lines.partner_type', LedgerParty::PARTNER_TYPES[$party['type']])
                    ->where('journal_entry_lines.partner_id', $party['id']))
                ->orWhereIn('journal_entry_lines.partner_name', $this->namesInBooks($party['type'], $party['id']))));
    }

    //--------------------------------------------------
    /** @return string[] what the old books call this party */
    private function namesInBooks(string $type, int $id): array
    {
        return once(fn () => match ($type) {
            LedgerParty::STUDENT => $this->studentCodes([$id])[$id] ?? [],
            LedgerParty::SUPPLIER => DB::table('inventory_suppliers')->where('id', $id)->pluck('name')->all(),
            default => [],
        });
    }

    //--------------------------------------------------
    /**
     * Lines of the period found by the search box, each one with the movement of its group up to it.
     *
     * @param  string|null  $groupColumns  SQL of the group the balance runs in; without it the balance runs over all lines
     * @param  callable(Builder $period, Collection $found): mixed|null  $narrow  keeps only the groups the found lines are in
     * @return array{lines: Collection, totals: array{count: int, debit: float, credit: float, is_truncated: bool}}
     */
    private function searchLedgerLines(array $filters, string $fromDate, string $toDate, ?string $groupColumns = null, ?callable $narrow = null): array
    {
        $period = fn () => $this->ledgerLines($filters)->whereBetween('journal_entries.entry_date', [$fromDate, $toDate]);

        // The first lines found, each one with the totals of all that was found
        $matching = $this->inLedgerOrder($this->whereEveryWord($period(), $filters['search'], $this->matchLine(...)))
            ->limit($this->searchLimit)
            ->selectRaw('journal_entry_lines.id, COUNT(*) OVER () as lines_count, SUM(journal_entry_lines.debit) OVER () as debit, SUM(journal_entry_lines.credit) OVER () as credit')
            ->get();
        $totals = $matching->first();

        $lines = $this->movementLines()
            ->whereIn('journal_entry_lines.id', $matching->pluck('id'))
            ->get();

        if ($lines->isNotEmpty()) {
            $partition = $groupColumns ? "PARTITION BY {$groupColumns}" : '';
            $running = $period()->when($narrow !== null, fn ($q) => $narrow($q, $lines))
                ->selectRaw("journal_entry_lines.id, SUM(journal_entry_lines.debit - journal_entry_lines.credit) OVER (
                    {$partition}
                    ORDER BY journal_entries.entry_date, journal_entries.id, journal_entry_lines.line_order, journal_entry_lines.id
                    ROWS UNBOUNDED PRECEDING
                ) as movement");

            $movements = DB::query()->fromSub($running, 'running')->whereIn('id', $lines->pluck('id'))->pluck('movement', 'id');
            $lines->each(fn ($line) => $line->movement_to_date = (float) $movements[$line->id]);
        }

        return [
            'lines' => $lines,
            'totals' => [
                'count' => (int) ($totals->lines_count ?? 0),
                'debit' => round((float) ($totals->debit ?? 0), 3),
                'credit' => round((float) ($totals->credit ?? 0), 3),
                'is_truncated' => ($totals->lines_count ?? 0) > $this->searchLimit,
            ],
        ];
    }

    //--------------------------------------------------
    /**
     * One word of the search box against everything a ledger line shows.
     */
    private function matchLine(Builder $query, string $like, string $word): void
    {
        $query->whereAny([
            'journal_entries.entry_number',
            'journal_entries.reference',
            'journal_entries.narration',
            'journal_entry_lines.description',
            'journal_entry_lines.partner_name',
        ], 'like', $like)
            ->orWhereIn('journal_entry_lines.partner_name', $this->codesOfNames($like))
            ->orWhereIn('journal_entries.journal_id', DB::table('journal_translations')->select('journal_id')->where('name', 'like', $like))
            ->orWhereIn('journal_entry_lines.cost_center_id', DB::table('accounting_cost_center_translations')->select('cost_center_id')->where('name', 'like', $like));

        $amount = str_replace(',', '', $word);

        if (is_numeric($amount)) {
            $query->orWhere('journal_entry_lines.debit', $amount)->orWhere('journal_entry_lines.credit', $amount);
        }
    }

    //--------------------------------------------------
    /**
     * Balance after each line. Lines found by a search are not consecutive, so they
     * carry the movement up to them.
     */
    private function addRunningBalance(iterable $movements, float $opening, bool $isDebitNormal): void
    {
        $movement = 0.0;

        foreach ($movements as $line) {
            $movement = $line->movement_to_date ?? $movement + (float) $line->debit - (float) $line->credit;
            $line->running_balance = round($opening + ($isDebitNormal ? $movement : -$movement), 4);
        }
    }

    //--------------------------------------------------
    /**
     * Lines with everything they show, in the order of the ledger.
     */
    private function movementLines()
    {
        return $this->inLedgerOrder(JournalEntryLine::query()
            ->with([
                'account.translations',
                'journalEntry.journal.translations',
                'costCenter.translations',
            ])
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->whereNull('journal_entries.deleted_at')
            ->select([
                'journal_entry_lines.*',
                'journal_entries.entry_date as entry_date',
                'journal_entries.entry_number as entry_number',
                'journal_entries.reference as reference_number',
                'journal_entries.narration as entry_narration',
            ])
            ->selectRaw("{$this->partyType()} as party_type"));
    }

    //--------------------------------------------------
    private function inLedgerOrder($query)
    {
        return $query
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entries.id')
            ->orderBy('journal_entry_lines.line_order')
            ->orderBy('journal_entry_lines.id');
    }
}
