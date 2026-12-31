<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Repositories\Concerns\QueriesLedgerLines;
use Modules\Accounting\Repositories\Contracts\LedgerReportRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;

class LedgerReportRepository implements LedgerReportRepositoryInterface
{
    use QueriesLedgerLines;

    /** Entries whose lines are read at a time when every movement is listed. */
    private const BATCH = 500;

    /** SQL of what makes two lines belong to the same group. */
    private const GROUP_COLUMNS = [
        'entry' => 'journal_entries.id',
        'cost_center' => 'journal_entry_lines.cost_center_id',
    ];

    /** @var array<string, string>|null  kept because every line asks for them */
    private ?array $sameNames = null;

    /** @var array<string, string>|null  code => name */
    private ?array $students = null;

    //--------------------------------------------------
    public function totals(array $filters): array
    {
        // The groups need them too, to know what is left without a party
        return once(fn () => $this->amounts($this->withOpeningAndPeriod($this->linesOfEntity($filters), $filters)->first()));
    }

    //--------------------------------------------------
    public function movements(array $filters, float $opening, bool $isDebitNormal, int $page, int $perPage): array
    {
        $from = ($page - 1) * $perPage;
        $to = $from + $perPage;

        // The entries that have a line on this page, each one with the lines and the movement before it
        $entries = DB::query()
            ->fromSub(
                DB::query()
                    ->fromSub($this->entriesOfPeriod($filters), 'entries')
                    ->selectRaw('id, entry_date, lines_count,
                        SUM(lines_count) OVER (ORDER BY entry_date, id ROWS UNBOUNDED PRECEDING) - lines_count as lines_before,
                        SUM(net) OVER (ORDER BY entry_date, id ROWS UNBOUNDED PRECEDING) - net as net_before'),
                'entries'
            )
            ->where('lines_before', '<', $to)
            ->whereRaw('lines_before + lines_count > ?', [$from])
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $lines = $this->linesOfEntries($filters, $entries->pluck('id')->all());
        $first = $entries->first();

        // An entry may have started on the page before
        $skipped = max(0, $from - (int) ($first->lines_before ?? 0));
        $movement = (float) ($first->net_before ?? 0) + $this->net($lines->take($skipped));
        $lines = $lines->slice($skipped, $perPage)->values();

        $broughtForward = $opening + ($isDebitNormal ? $movement : -$movement);
        $this->addRunningBalance($lines, $broughtForward, $isDebitNormal);

        return ['lines' => $lines, 'brought_forward' => $broughtForward];
    }

    //--------------------------------------------------
    public function eachMovement(array $filters, float $opening, bool $isDebitNormal): LazyCollection
    {
        return LazyCollection::make(function () use ($filters, $opening, $isDebitNormal) {
            $entryIds = $this->entriesOfPeriod($filters)
                ->orderBy('journal_entries.entry_date')
                ->orderBy('journal_entries.id')
                ->pluck('id');

            foreach ($entryIds->chunk(self::BATCH) as $ids) {
                $lines = $this->linesOfEntries($filters, $ids->all());
                $this->addRunningBalance($lines, $opening, $isDebitNormal);
                $opening = (float) ($lines->last()->running_balance ?? $opening);

                yield from $lines->all();
            }
        });
    }

    //--------------------------------------------------
    public function searchMovements(array $filters, float $opening, bool $isDebitNormal): array
    {
        $found = $this->searchLedgerLines($this->withEntityAccounts($filters), $filters['from_date'], $filters['to_date']);
        $this->addRunningBalance($found['lines'], $opening, $isDebitNormal);

        return $found;
    }

    //--------------------------------------------------
    public function groups(array $filters, string $groupBy, int $page, int $perPage): array
    {
        if ($groupBy === 'entry') {
            $entries = $this->entriesOfPeriod($filters);

            return [
                'groups' => $this->entryGroups($entries->orderBy('journal_entries.entry_date')->orderBy('journal_entries.id')->forPage($page, $perPage)),
                'count' => $this->linesOfPeriod($filters)->distinct()->count('journal_entries.id'),
            ];
        }

        $groups = $groupBy === 'party' ? $this->partyGroups($filters) : $this->costCenterGroups($filters);

        return ['groups' => $groups->forPage($page, $perPage)->values(), 'count' => $groups->count()];
    }

    //--------------------------------------------------
    public function movementsOfGroups(array $filters, string $groupBy, Collection $groups): Collection
    {
        $keys = $groups->pluck('key')->all();

        if (! $keys) {
            return collect();
        }

        $movements = $this->applyLedgerFilters($this->movementLines(), $this->withEntityAccounts($filters))
            ->whereBetween('journal_entries.entry_date', [$filters['from_date'], $filters['to_date']])
            ->where(fn ($query) => $this->whereGroups($query, $groupBy, $keys))
            ->get()
            ->groupBy(fn ($line) => $this->groupKey($line, $groupBy));

        return $this->balancedMovements($movements, $groups);
    }

    //--------------------------------------------------
    public function searchGroups(array $filters, string $groupBy): array
    {
        $found = $this->searchLedgerLines(
            $this->withEntityAccounts($filters),
            $filters['from_date'],
            $filters['to_date'],
            $this->groupColumns($groupBy),
            fn (Builder $period, Collection $lines) => match ($groupBy) {
                'entry' => $period->whereIn('journal_entries.id', $lines->pluck('journal_entry_id')->unique()),
                'party' => $period->where(fn ($either) => $either
                    ->whereIn('journal_entry_lines.partner_name', $lines->pluck('partner_name')->filter()->unique())
                    ->when($lines->contains('partner_name', null), fn ($none) => $none->orWhereNull('journal_entry_lines.partner_name'))),
                default => $period,
            }
        );

        $movements = $found['lines']->groupBy(fn ($line) => $this->groupKey($line, $groupBy));
        $groups = match ($groupBy) {
            'entry' => $this->entryGroups($this->entriesOfPeriod($filters)
                ->whereIn('journal_entries.id', $movements->keys())
                ->orderBy('journal_entries.entry_date')
                ->orderBy('journal_entries.id')),
            'party' => $this->partyGroups($filters),
            default => $this->costCenterGroups($filters),
        };
        $groups = $groups->filter(fn (array $group) => $movements->has($group['key']))->values();

        return [
            'groups' => $groups,
            'movements' => $this->balancedMovements($movements, $groups),
            'totals' => $found['totals'],
        ];
    }

    //--------------------------------------------------
    public function parties(?string $type, string $search, ?int $entityId, int $page, int $perPage): Collection
    {
        $lines = DB::table('journal_entry_lines')
            ->when($type, fn ($q) => $q->whereRaw($this->partyType() . ' = ?', [$type]), fn ($q) => $q->whereRaw($this->partyType() . ' IS NOT NULL'))
            ->when($entityId, fn ($q) => $q->whereIn('journal_entry_lines.account_id', $this->entityAccountIds($entityId)));

        return $this->whereEveryWord($lines, $search, fn ($q, string $like) => $q
            ->where('journal_entry_lines.partner_name', 'like', $like)
            ->orWhereIn('journal_entry_lines.partner_name', $this->codesOfNames($like)))
            ->groupByRaw('party_type, journal_entry_lines.partner_name')
            ->orderByRaw('MAX(journal_entry_lines.partner_name)')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->selectRaw("{$this->partyType()} as party_type, MAX(journal_entry_lines.partner_name) as partner_name")
            ->get()
            ->map(fn ($line) => ['key' => $this->partyKey($line), 'type' => $line->party_type, 'name' => (string) $this->partyLabel($line->partner_name)]);
    }

    //--------------------------------------------------
    public function partyName(string $key, ?int $entityId): ?string
    {
        return $this->partyLabel($this->whereParty(DB::table('journal_entry_lines'), $key)
            ->when($entityId, fn ($q) => $q->whereIn('journal_entry_lines.account_id', $this->entityAccountIds($entityId)))
            ->max('journal_entry_lines.partner_name'));
    }

    //--------------------------------------------------
    public function partyKey(object $line): string
    {
        return LedgerParty::key($line->party_type, $this->sameNames()[$line->partner_name] ?? $line->partner_name);
    }

    //--------------------------------------------------
    public function partyLabel(?string $partnerName): ?string
    {
        // Every student of the books at once: a report asks for hundreds of them
        $this->students ??= $this->studentNames(DB::table('journal_entry_lines')->where('partner_name', 'like', 'S%')->distinct()->pluck('partner_name')->all());

        return isset($this->students[$partnerName]) ? "{$partnerName} - {$this->students[$partnerName]}" : $partnerName;
    }

    //--------------------------------------------------
    public function account(int $id): ?Account
    {
        return Account::query()->with('translations')->find($id);
    }

    //--------------------------------------------------
    /**
     * The database takes "أحمد" and "احمد" for one name. Each name gives the one name
     * its group goes by.
     *
     * @return array<string, string>
     */
    private function sameNames(): array
    {
        $names = fn () => DB::table('journal_entry_lines')
            ->whereNotNull('partner_name')
            ->groupBy('partner_name')
            ->selectRaw('partner_name, MIN(BINARY partner_name) as same_name');

        return $this->sameNames ??= DB::query()
            ->fromSub($names()->groupByRaw('BINARY partner_name'), 'written')
            ->joinSub($names(), 'names', 'names.partner_name', '=', 'written.partner_name')
            ->pluck('names.same_name', 'written.same_name')
            ->all();
    }

    //--------------------------------------------------
    /**
     * The entries of the period that have lines matching the filters, each one with their number and amounts.
     */
    private function entriesOfPeriod(array $filters): Builder
    {
        return $this->linesOfPeriod($filters)
            ->groupBy('journal_entries.id', 'journal_entries.entry_date')
            ->selectRaw('journal_entries.id, journal_entries.entry_date, COUNT(*) as lines_count,
                SUM(journal_entry_lines.debit) as debit, SUM(journal_entry_lines.credit) as credit,
                SUM(journal_entry_lines.debit - journal_entry_lines.credit) as net');
    }

    //--------------------------------------------------
    /**
     * @param  Builder  $entries  a query of entriesOfPeriod()
     */
    private function entryGroups(Builder $entries): Collection
    {
        return DB::query()
            ->fromSub($entries, 'page')
            ->join('journal_entries', 'journal_entries.id', '=', 'page.id')
            ->orderBy('page.entry_date')
            ->orderBy('page.id')
            ->get(['page.*', 'journal_entries.entry_number', 'journal_entries.narration'])
            ->map(fn ($entry) => [
                'key' => (string) $entry->id,
                'title' => $entry->entry_number . ' — ' . $entry->entry_date,
                'note' => $entry->narration,
                'is_debit_normal' => true,
                'opening' => 0.0,
                'debit' => (float) $entry->debit,
                'credit' => (float) $entry->credit,
                'count' => (int) $entry->lines_count,
            ]);
    }

    //--------------------------------------------------
    /**
     * Every party with a balance or a movement, by name, then the lines without a party.
     */
    private function partyGroups(array $filters): Collection
    {
        // The lines without a party are most of the ledger, so they are what the parties leave of it
        $lines = $this->linesOfEntity($filters)
            ->whereRaw($this->partyType() . ' IS NOT NULL')
            ->groupByRaw('party_type, journal_entry_lines.partner_name')
            ->selectRaw("{$this->partyType()} as party_type, MAX(journal_entry_lines.partner_name) as partner_name");

        $parties = $this->withOpeningAndPeriod($lines, $filters)->get()->map(function ($line) {
            $key = $this->partyKey($line);

            return [
                'key' => $key,
                'title' => (string) $this->partyLabel($line->partner_name),
                'note' => LedgerParty::types()[LedgerParty::type($key)] ?? null,
                'is_debit_normal' => LedgerParty::isDebitNormal(LedgerParty::type($key)),
                ...$this->amounts($line),
            ];
        });

        if (! empty($filters['party_type']) || (! empty($filters['party']) && $filters['party'] !== LedgerParty::NONE)) {
            return $this->movedGroups($parties)->sortBy('title')->values();
        }

        $all = $this->totals($filters);
        $without = array_map(fn (string $column) => $all[$column] - $parties->sum($column), ['opening' => 'opening', 'debit' => 'debit', 'credit' => 'credit', 'count' => 'count']);

        return $this->movedGroups($parties)->sortBy('title')->values()->concat($this->movedGroups(collect([[
            'key' => LedgerParty::NONE,
            'title' => __('Without a party'),
            'note' => null,
            'is_debit_normal' => true,
            ...$without,
        ]])));
    }

    //--------------------------------------------------
    /**
     * Every cost center with a balance or a movement, by code, then the lines without a cost center.
     */
    private function costCenterGroups(array $filters): Collection
    {
        $totals = $this->withOpeningAndPeriod(
            $this->linesOfEntity($filters)->groupBy('journal_entry_lines.cost_center_id')->select('journal_entry_lines.cost_center_id'),
            $filters
        )->get();

        $centers = CostCenter::query()->with('translations')->findMany($totals->pluck('cost_center_id')->filter())->keyBy('id');

        return $this->movedGroups($totals->map(function ($total) use ($centers) {
            $center = $centers->get($total->cost_center_id);

            return [
                'key' => (string) ($total->cost_center_id ?? 'none'),
                'title' => $center ? "{$center->code} - {$center->name}" : __('Without a cost center'),
                'note' => null,
                'is_debit_normal' => true,
                ...$this->amounts($total),
            ];
        }))->sortBy(fn (array $group) => [$group['key'] === 'none', $group['title']])->values();
    }

    //--------------------------------------------------
    private function groupColumns(string $groupBy): string
    {
        return self::GROUP_COLUMNS[$groupBy] ?? "{$this->partyType()}, journal_entry_lines.partner_name";
    }

    //--------------------------------------------------
    private function movedGroups(Collection $groups): Collection
    {
        return $groups->filter(fn (array $group) => $group['count'] > 0 || abs($group['opening']) >= 0.0005);
    }

    //--------------------------------------------------
    private function balancedMovements(Collection $movements, Collection $groups): Collection
    {
        foreach ($groups as $group) {
            $opening = $group['is_debit_normal'] ? $group['opening'] : -$group['opening'];
            $this->addRunningBalance($movements->get($group['key'], []), $opening, $group['is_debit_normal']);
        }

        return $movements;
    }

    //--------------------------------------------------
    private function whereGroups($query, string $groupBy, array $keys): void
    {
        match ($groupBy) {
            'entry' => $query->whereIn('journal_entries.id', $keys),
            'party' => array_walk($keys, fn (string $key) => $query->orWhere(fn ($party) => $this->whereParty($party, $key))),
            default => $query
                ->whereIn('journal_entry_lines.cost_center_id', array_filter($keys, 'is_numeric'))
                ->when(in_array('none', $keys, true), fn ($none) => $none->orWhereNull('journal_entry_lines.cost_center_id')),
        };
    }

    //--------------------------------------------------
    private function groupKey(object $line, string $groupBy): string
    {
        return match ($groupBy) {
            'entry' => (string) $line->journal_entry_id,
            'party' => $this->partyKey($line),
            default => (string) ($line->cost_center_id ?? 'none'),
        };
    }

    //--------------------------------------------------
    private function linesOfEntries(array $filters, array $entryIds): Collection
    {
        return $this->applyLedgerFilters($this->movementLines(), $this->withEntityAccounts($filters))
            ->whereIn('journal_entry_lines.journal_entry_id', $entryIds)
            ->get();
    }

    //--------------------------------------------------
    private function linesOfPeriod(array $filters): Builder
    {
        return $this->linesOfEntity($filters)->whereBetween('journal_entries.entry_date', [$filters['from_date'], $filters['to_date']]);
    }

    //--------------------------------------------------
    private function linesOfEntity(array $filters): Builder
    {
        return $this->ledgerLines($this->withEntityAccounts($filters));
    }

    //--------------------------------------------------
    /**
     * An entity owns its accounts, so its lines are the lines of these accounts.
     */
    private function withEntityAccounts(array $filters): array
    {
        // Without an entity it is the ledger of every entity
        if (empty($filters['entity_id']) || ! empty($filters['account_id'])) {
            return $filters;
        }

        $ofEntity = $this->entityAccountIds((int) $filters['entity_id']);

        return [
            ...$filters,
            'account_ids' => isset($filters['account_ids']) ? array_values(array_intersect($filters['account_ids'], $ofEntity)) : $ofEntity,
        ];
    }

    //--------------------------------------------------
    /**
     * @return int[]
     */
    private function entityAccountIds(int $entityId): array
    {
        return once(fn () => Account::query()->where('entity_id', $entityId)->pluck('id')->all());
    }

    //--------------------------------------------------
    /**
     * Adds up the balance before the period and the movement in it, in one pass.
     */
    private function withOpeningAndPeriod(Builder $lines, array $filters): Builder
    {
        $before = 'journal_entries.entry_date < ?';
        $from = [$filters['from_date']];

        return $lines
            ->where('journal_entries.entry_date', '<=', $filters['to_date'])
            ->selectRaw("SUM(CASE WHEN {$before} THEN journal_entry_lines.debit - journal_entry_lines.credit ELSE 0 END) as opening", $from)
            ->selectRaw("SUM(CASE WHEN {$before} THEN 0 ELSE journal_entry_lines.debit END) as debit", $from)
            ->selectRaw("SUM(CASE WHEN {$before} THEN 0 ELSE journal_entry_lines.credit END) as credit", $from)
            ->selectRaw("SUM(CASE WHEN {$before} THEN 0 ELSE 1 END) as lines_count", $from);
    }

    //--------------------------------------------------
    /**
     * @return array{opening: float, debit: float, credit: float, count: int}
     */
    private function amounts(?object $totals): array
    {
        return [
            'opening' => (float) ($totals->opening ?? 0),
            'debit' => (float) ($totals->debit ?? 0),
            'credit' => (float) ($totals->credit ?? 0),
            'count' => (int) ($totals->lines_count ?? 0),
        ];
    }

    //--------------------------------------------------
    private function net(Collection $lines): float
    {
        return $lines->sum(fn ($line) => (float) $line->debit - (float) $line->credit);
    }
}
