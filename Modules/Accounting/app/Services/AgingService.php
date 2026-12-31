<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Accounting\Repositories\Contracts\AgingRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\LedgerReportRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;

/**
 * Aging of the receivables and payables from the journal entries, party by party.
 *
 * What a party paid settles its oldest charges first, so what is still open is the latest of
 * its charges. A party that paid more than it was charged has a credit balance, shown in a
 * column of its own: the total is the balance of the accounts in the ledger.
 */
class AgingService
{
    public const RECEIVABLE = 'receivable';

    public const PAYABLE = 'payable';

    /** Last day overdue of each bucket; the last bucket has no end. */
    private const BUCKETS = ['current' => 0, 'd1_30' => 30, 'd31_60' => 60, 'd61_90' => 90, 'over_90' => null];

    private const ZERO = 0.0005;

    //--------------------------------------------------
    public function __construct(
        protected AgingRepositoryInterface $aging,
        protected LedgerReportRepositoryInterface $ledger
    ) {}

    //--------------------------------------------------
    public static function bucketLabels(): array
    {
        return [
            'current' => __('Not yet due'),
            'd1_30' => __('1 - 30 days'),
            'd31_60' => __('31 - 60 days'),
            'd61_90' => __('61 - 90 days'),
            'over_90' => __('Over 90 days'),
        ];
    }

    //--------------------------------------------------
    /** The columns of the report: the buckets, then the credit balances. */
    public static function columnLabels(): array
    {
        return [...self::bucketLabels(), 'advance' => __('Paid in advance')];
    }

    //--------------------------------------------------
    public function report(array $filters): array
    {
        $entityId = ! empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = ! empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $asOf = Carbon::parse($filters['as_of'] ?? now())->toDateString();
        $type = in_array($filters['type'] ?? null, ['receivables', 'payables'], true) ? $filters['type'] : 'all';

        return [
            'as_of' => $asOf,
            'receivables' => $type === 'payables' ? null : $this->side(self::RECEIVABLE, $entityId, $costCenterId, $asOf),
            'payables' => $type === 'receivables' ? null : $this->side(self::PAYABLE, $entityId, $costCenterId, $asOf),
            'filters' => ['entity_id' => $entityId, 'cost_center_id' => $costCenterId, 'as_of' => $asOf, 'type' => $type],
        ];
    }

    //--------------------------------------------------
    /** Balance of the side in the ledger. */
    public function ledgerBalance(string $side, ?int $entityId, ?int $costCenterId, string $asOf): float
    {
        return round($this->aging->accounts($side, $entityId, $costCenterId, $asOf)->sum('balance'), 3);
    }

    //--------------------------------------------------
    /**
     * @return array{count: int, amount: float}
     */
    public function overduePayables(?int $entityId, ?int $costCenterId, string $asOf): array
    {
        $payables = $this->side(self::PAYABLE, $entityId, $costCenterId, $asOf);

        return [
            'count' => count(array_filter($payables['documents'], fn (array $document) => $document['days'] > 0)),
            'amount' => $payables['overdue'],
        ];
    }

    //--------------------------------------------------
    private function side(string $side, ?int $entityId, ?int $costCenterId, string $asOf): array
    {
        $accounts = $this->aging->accounts($side, $entityId, $costCenterId, $asOf);
        $accountIds = $accounts->pluck('id')->all();

        $parties = $this->aging->parties($side, $accountIds, $costCenterId, $asOf, $this->periodStarts($asOf));
        $codes = $side === self::PAYABLE ? $this->aging->supplierCodes($parties->pluck('partner_name')->filter()->all()) : collect();

        $rows = $parties
            ->map(fn (object $party) => $this->partyRow($party, $codes))
            ->sortByDesc('balance')
            ->values()
            ->all();

        $totals = [];
        foreach ([...array_keys(self::BUCKETS), 'advance', 'balance'] as $column) {
            $totals[$column] = round(array_sum(array_column($rows, $column)), 3);
        }

        $ledger = round($accounts->sum('balance'), 3);

        return [
            'parties' => $rows,
            'documents' => $side === self::PAYABLE ? $this->openDocuments($rows, $accountIds, $costCenterId, $asOf) : [],
            'totals' => $totals,
            'total' => $totals['balance'],
            'overdue' => round($totals['d1_30'] + $totals['d31_60'] + $totals['d61_90'] + $totals['over_90'], 3),
            'accounts' => $accounts->filter(fn (object $account) => abs($account->balance) >= self::ZERO)->values()->all(),
            // The main account of them all, to open a party on these accounts only
            'main_account_id' => $accounts->pluck('parent_id')->unique()->count() === 1 ? $accounts->first()->parent_id : null,
            'ledger' => $ledger,
            'difference' => round($ledger - $totals['balance'], 3) + 0.0,
        ];
    }

    //--------------------------------------------------
    /**
     * First due day of each bucket, the latest first.
     *
     * @return array<int, ?string>
     */
    private function periodStarts(string $asOf): array
    {
        return array_map(
            fn (?int $days) => $days === null ? null : Carbon::parse($asOf)->subDays($days)->toDateString(),
            array_values(self::BUCKETS)
        );
    }

    //--------------------------------------------------
    private function partyRow(object $party, Collection $codes): array
    {
        $key = $this->ledger->partyKey($party);
        $type = $party->party_type;
        $balance = (float) $party->balance;
        $open = max($balance, 0);
        $buckets = [];

        foreach (array_keys(self::BUCKETS) as $index => $bucket) {
            $amount = min($open, (float) $party->{"period_{$index}"});
            $open = round($open - $amount, 4);
            $buckets[$bucket] = round($amount, 3);
        }

        return [
            'key' => $key === LedgerParty::NONE ? null : $key,
            'party' => $this->ledger->partyLabel($party->partner_name) ?: __('Without a party'),
            'party_code' => $codes[$party->partner_name] ?? null,
            'party_type' => LedgerParty::types()[$type] ?? null,
            'supplier' => $type === LedgerParty::SUPPLIER ? $party->partner_name : null,
            ...$buckets,
            'advance' => round(min($balance, 0), 3),
            'balance' => round($balance, 3),
        ];
    }

    //--------------------------------------------------
    /**
     * The charges that make up what each supplier is still owed, the longest overdue first.
     */
    private function openDocuments(array $rows, array $accountIds, ?int $costCenterId, string $asOf): array
    {
        $owed = array_filter($rows, fn (array $row) => $row['supplier'] && $row['balance'] > 0);
        $names = array_column($owed, 'supplier', 'key');
        $open = array_column($owed, 'balance', 'key');
        $documents = [];

        foreach ($this->aging->supplierCharges($accountIds, array_values($names), $costCenterId, $asOf) as $charge) {
            $key = $this->ledger->partyKey($charge);
            $amount = (float) $charge->amount;
            $remaining = min($open[$key], $amount);

            if ($remaining < self::ZERO) {
                continue;
            }

            $open[$key] = round($open[$key] - $remaining, 4);
            $days = max(0, (int) Carbon::parse($charge->due_date)->diffInDays($asOf, false));

            $documents[] = [
                'document' => $charge->invoice_number ?: $charge->entry_number,
                'invoice_id' => $charge->invoice_id,
                'party' => $names[$key],
                'date' => Carbon::parse($charge->entry_date)->toDateString(),
                'due_date' => Carbon::parse($charge->due_date)->toDateString(),
                'total' => round($amount, 3),
                'paid' => round($amount - $remaining, 3),
                'remaining' => round($remaining, 3),
                'days' => $days,
                'days_label' => $days > 0 ? (string) $days : '—',
            ];
        }

        usort($documents, fn (array $a, array $b) => $b['days'] <=> $a['days']);

        return $documents;
    }
}
