<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Repositories\Concerns\QueriesLedgerLines;
use Modules\Accounting\Repositories\Contracts\AgingRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;
use Modules\Inventory\Models\Supplier;

class AgingRepository implements AgingRepositoryInterface
{
    use QueriesLedgerLines;

    /** Column that raises the balance of the side, then the one that settles it. */
    private const COLUMNS = [
        'receivable' => ['journal_entry_lines.debit', 'journal_entry_lines.credit'],
        'payable' => ['journal_entry_lines.credit', 'journal_entry_lines.debit'],
    ];

    /** An invoice is due on its due date, anything else on the day of its entry. */
    private const DUE_DATE = 'COALESCE(invoices.due_date, journal_entries.entry_date)';

    //--------------------------------------------------
    public function accounts(string $side, ?int $entityId, ?int $costCenterId, string $asOf): Collection
    {
        $accounts = Account::query()
            ->with('translations')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->where('is_group', false)
            ->where(function ($query) use ($side) {
                foreach (config("accounting.aging.{$side}_prefixes") as $prefix) {
                    $query->orWhere('code', 'like', $prefix . '%');
                }
            })
            ->orderBy('code')
            ->get();

        $balances = $this->lines($accounts->modelKeys(), $costCenterId, $asOf)
            ->groupBy('journal_entry_lines.account_id')
            ->selectRaw("journal_entry_lines.account_id, {$this->balance($side)} as balance")
            ->pluck('balance', 'account_id');

        return $accounts->toBase()->map(fn (Account $account) => (object) [
            'id' => $account->id,
            'parent_id' => $account->parent_id,
            'code' => $account->code,
            'name' => $account->name,
            'balance' => round((float) ($balances[$account->id] ?? 0), 3),
        ]);
    }

    //--------------------------------------------------
    public function parties(string $side, array $accountIds, ?int $costCenterId, string $asOf, array $periodStarts): Collection
    {
        [$charge] = self::COLUMNS[$side];
        $dueDate = $side === 'payable' ? self::DUE_DATE : 'journal_entries.entry_date';
        $cases = '';
        $dates = [];

        foreach ($periodStarts as $index => $start) {
            $cases .= $start ? " WHEN {$dueDate} >= ? THEN {$index}" : " ELSE {$index}";
            array_push($dates, ...array_filter([$start]));
        }

        $columns = implode(', ', array_map(
            fn (int $index) => "SUM(IF(period = {$index}, charge, 0)) as period_{$index}",
            array_keys($periodStarts)
        ));

        $lines = $this->lines($accountIds, $costCenterId, $asOf)
            ->when($side === 'payable', fn ($q) => $this->joinInvoices($q))
            ->selectRaw("{$this->partyType()} as party_type, journal_entry_lines.partner_name,
                {$charge} as charge, " . implode(' - ', self::COLUMNS[$side]) . " as net, CASE{$cases} END as period", $dates);

        return DB::query()->fromSub($lines, 'party_lines')
            ->groupBy('party_type', 'partner_name')
            ->havingRaw('ABS(SUM(net)) >= 0.0005')
            ->selectRaw("party_type, MAX(partner_name) as partner_name, SUM(net) as balance, {$columns}")
            ->get();
    }

    //--------------------------------------------------
    public function supplierCharges(array $accountIds, array $names, ?int $costCenterId, string $asOf): Collection
    {
        return $this->joinInvoices($this->lines($accountIds, $costCenterId, $asOf))
            ->whereRaw($this->partyType() . ' = ?', [LedgerParty::SUPPLIER])
            ->whereIn('journal_entry_lines.partner_name', $names)
            ->where('journal_entry_lines.credit', '>', 0)
            ->orderByRaw(self::DUE_DATE . ' DESC')
            ->orderByDesc('journal_entry_lines.id')
            ->selectRaw("{$this->partyType()} as party_type, journal_entry_lines.partner_name, " . 'journal_entries.id as entry_id, journal_entries.entry_number, journal_entries.entry_date, '
                . self::DUE_DATE . ' as due_date, invoices.id as invoice_id, invoices.invoice_number, journal_entry_lines.credit as amount')
            ->get();
    }

    //--------------------------------------------------
    public function supplierCodes(array $names): Collection
    {
        return Supplier::query()->withTrashed()->whereIn('name', $names)->pluck('code', 'name');
    }

    //--------------------------------------------------
    /** An entity owns its accounts, so its lines are the lines of these accounts. */
    private function lines(array $accountIds, ?int $costCenterId, string $asOf): Builder
    {
        return $this->ledgerLines(['account_ids' => $accountIds, 'cost_center_id' => $costCenterId])
            ->where('journal_entries.entry_date', '<=', $asOf);
    }

    //--------------------------------------------------
    /** One invoice at most for an entry, so a line is never counted twice. */
    private function joinInvoices(Builder $lines): Builder
    {
        $invoices = DB::table('inventory_purchase_invoices')
            ->whereNull('deleted_at')
            ->whereNotNull('journal_entry_id')
            ->groupBy('journal_entry_id')
            ->selectRaw('journal_entry_id, MIN(id) as id, MIN(invoice_number) as invoice_number, MIN(due_date) as due_date');

        return $lines->leftJoinSub($invoices, 'invoices', 'invoices.journal_entry_id', '=', 'journal_entries.id');
    }

    //--------------------------------------------------
    private function balance(string $side): string
    {
        [$charge, $settlement] = self::COLUMNS[$side];

        return "SUM({$charge}) - SUM({$settlement})";
    }
}
