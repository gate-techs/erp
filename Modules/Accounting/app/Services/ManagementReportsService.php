<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\CashAccount;
use Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Services\StockCardService;

/**
 * Management reports added on 2026-12-16 (fourth batch):
 *   1. Item card and stock movement (opening, in, out, closing)
 *   2. Manager dashboard (cash, receivables, payables, month expenses)
 *
 * The aging of receivables and payables is in AgingService.
 *
 * There is no VAT/tax report and no tax is assumed anywhere in these numbers.
 */
class ManagementReportsService
{
    public function __construct(
        protected CostCenterRepositoryInterface $costCenters,
        protected ReportPrintService $reportPrint,
        protected FiscalYearService $fiscalYears,
        protected AgingService $aging,
        protected StockCardService $stockCard
    ) {}

    //==================================================================
    // 1. Item card / stock movement
    //==================================================================

    public function getItemCardData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $itemId = !empty($filters['item_id']) ? (int) $filters['item_id'] : null;
        $warehouseId = !empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;
        $fromDate = $filters['from_date'] ?? now()->startOfMonth()->toDateString();
        $toDate = $filters['to_date'] ?? now()->toDateString();

        $items = Item::query()
            ->with(['translations', 'category.translations', 'unit.translations'])
            ->when($itemId, fn ($q) => $q->where('id', $itemId))
            ->orderBy('code')
            ->get();

        $scope = ['entity_id' => $entityId, 'cost_center_id' => $costCenterId, 'item_id' => $itemId, 'warehouse_id' => $warehouseId, 'to_date' => $toDate];
        $movements = $this->stockCard->movements($scope);
        $recordedStock = $costCenterId ? [] : $this->stockCard->recordedStock($scope);
        $rows = [];
        $movementRows = [];
        $totals = ['opening_qty' => 0.0, 'in_qty' => 0.0, 'out_qty' => 0.0, 'closing_qty' => 0.0, 'in_amount' => 0.0, 'difference' => 0.0];

        foreach ($items as $item) {
            $openingQty = $inQty = $outQty = $inAmount = $running = 0.0;

            foreach ($movements[$item->id] ?? [] as $movement) {
                $quantity = $movement['quantity'];
                $running += $quantity;

                if ($movement['date'] < $fromDate) {
                    $openingQty += $quantity;
                    continue;
                }

                $inQty += max($quantity, 0);
                $outQty += max(-$quantity, 0);
                $inAmount += $quantity > 0 ? $movement['amount'] : 0;
                $movementRows[] = [
                    'item_code' => $item->code,
                    'item_name' => $item->name,
                    'date' => $movement['date'],
                    'document' => $movement['document'],
                    'url' => $movement['url'],
                    'party' => $movement['party'],
                    'in_qty' => round(max($quantity, 0), 4),
                    'out_qty' => round(max(-$quantity, 0), 4),
                    'unit_price' => $quantity ? round(abs($movement['amount'] / $quantity), 3) : 0.0,
                    'amount' => round(abs($movement['amount']), 3),
                    'balance_qty' => round($running, 4),
                ];
            }

            $closingQty = $openingQty + $inQty - $outQty;

            // Stock is recorded per warehouse, not per cost center: nothing to compare with the movements of one.
            // A fixed asset goes to the asset register, not to the stock.
            $recorded = $costCenterId || $item->is_fixed_asset ? null : ($recordedStock[$item->id] ?? 0.0);

            $rows[] = [
                'item' => $item,
                'code' => $item->code,
                'name' => $item->name,
                'unit' => $item->unit?->name,
                'opening_qty' => round($openingQty, 4),
                'in_qty' => round($inQty, 4),
                'out_qty' => round($outQty, 4),
                'closing_qty' => round($closingQty, 4),
                'in_amount' => round($inAmount, 3),
                'average_price' => $inQty > 0 ? round($inAmount / $inQty, 4) : 0.0,
                'recorded_qty' => $recorded === null ? null : round($recorded, 4),
                'difference' => $recorded === null ? null : round($recorded - $closingQty, 4),
            ];

            $totals['opening_qty'] += $openingQty;
            $totals['in_qty'] += $inQty;
            $totals['out_qty'] += $outQty;
            $totals['closing_qty'] += $closingQty;
            $totals['in_amount'] += $inAmount;
            $totals['difference'] += $recorded === null ? 0 : $recorded - $closingQty;
        }

        return [
            'rows' => $rows,
            'movements' => $movementRows,
            'summary' => array_map(fn ($v) => round($v, 3), $totals),
            'filters' => [
                'entity_id' => $entityId,
                'cost_center_id' => $costCenterId,
                'item_id' => $itemId,
                'warehouse_id' => $warehouseId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ],
        ];
    }

    public function itemOptions(): Collection
    {
        return Item::query()->with('translations')->orderBy('code')->get();
    }

    public function warehouseOptions(?int $entityId = null): Collection
    {
        return Warehouse::query()
            ->with('translations')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('id')
            ->get();
    }

    //==================================================================
    // 2. Manager dashboard
    //==================================================================

    public function getManagerDashboardData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $costCenterId = !empty($filters['cost_center_id']) ? (int) $filters['cost_center_id'] : null;
        $asOf = Carbon::parse($filters['as_of'] ?? now()->toDateString())->startOfDay();
        $monthStart = $asOf->copy()->startOfMonth();
        $monthEnd = $asOf->copy()->endOfMonth();

        $cash = $this->cashSnapshot($entityId, $costCenterId, $asOf);
        $receivables = $this->aging->ledgerBalance(AgingService::RECEIVABLE, $entityId, $costCenterId, $asOf->toDateString());
        $payables = $this->aging->ledgerBalance(AgingService::PAYABLE, $entityId, $costCenterId, $asOf->toDateString());

        $month = $this->periodTotals($entityId, $costCenterId, $monthStart, $monthEnd);
        $year = $this->periodTotals($entityId, $costCenterId, Carbon::parse($this->fiscalYears->yearStart($asOf->toDateString(), $entityId)), $monthEnd);

        return [
            'as_of' => $asOf->toDateString(),
            'month_label' => $monthStart->translatedFormat('F Y'),
            'cash' => $cash,
            'receivables' => round($receivables, 3),
            'payables' => round($payables, 3),
            'month' => $month,
            'year' => $year,
            'top_expenses' => $this->topExpenseAccounts($entityId, $costCenterId, $monthStart, $monthEnd),
            'overdue_payables' => $this->aging->overduePayables($entityId, $costCenterId, $asOf->toDateString()),
            'filters' => ['entity_id' => $entityId, 'cost_center_id' => $costCenterId, 'as_of' => $asOf->toDateString()],
        ];
    }

    protected function cashSnapshot(?int $entityId, ?int $costCenterId, Carbon $asOf): array
    {
        $accounts = CashAccount::query()
            ->with(['translations', 'account.translations'])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->where('is_active', true)
            ->orderBy('type')
            ->orderBy('id')
            ->get();

        $rows = [];
        $total = 0.0;

        foreach ($accounts as $cashAccount) {
            $balance = 0.0;
            if ($cashAccount->account_id) {
                $balance = $this->ledgerBalanceForAccount($cashAccount->account_id, $asOf, $costCenterId);
            }

            $rows[] = [
                'name' => $cashAccount->name,
                'type' => $cashAccount->type instanceof \BackedEnum ? $cashAccount->type->value : (string) $cashAccount->type,
                'account_id' => $cashAccount->account_id,
                'account_code' => $cashAccount->account?->code,
                'balance' => round($balance, 3),
            ];
            $total += $balance;
        }

        return ['rows' => $rows, 'total' => round($total, 3)];
    }

    protected function ledgerBalanceForAccount(int $accountId, Carbon $asOf, ?int $costCenterId = null): float
    {
        $totals = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->where('jel.account_id', $accountId)
            ->when($costCenterId, fn ($q) => $q->where('jel.cost_center_id', $costCenterId))
            ->whereDate('je.entry_date', '<=', $asOf->toDateString())
            ->selectRaw('COALESCE(SUM(jel.debit), 0) as total_debit, COALESCE(SUM(jel.credit), 0) as total_credit')
            ->first();

        return round((float) ($totals->total_debit ?? 0) - (float) ($totals->total_credit ?? 0), 3);
    }

    protected function periodTotals(?int $entityId, ?int $costCenterId, Carbon $from, Carbon $to): array
    {
        $rows = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'jel.account_id')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->whereBetween('je.entry_date', [$from->toDateString(), $to->toDateString()])
            ->when($entityId, fn ($q) => $q->where('je.entity_id', $entityId))
            ->when($costCenterId, fn ($q) => $q->where('jel.cost_center_id', $costCenterId))
            ->whereIn('a.account_type', [AccountType::INCOME->value, AccountType::EXPENSE->value])
            ->where('je.entry_type', '!=', JournalEntryType::CLOSING->value)
            ->groupBy('a.account_type')
            ->selectRaw('a.account_type, COALESCE(SUM(jel.debit), 0) as total_debit, COALESCE(SUM(jel.credit), 0) as total_credit')
            ->get()
            ->keyBy('account_type');

        $income = $rows->get(AccountType::INCOME->value);
        $expense = $rows->get(AccountType::EXPENSE->value);

        $revenue = round((float) ($income->total_credit ?? 0) - (float) ($income->total_debit ?? 0), 3);
        $expenses = round((float) ($expense->total_debit ?? 0) - (float) ($expense->total_credit ?? 0), 3);

        return [
            'from_date' => $from->toDateString(),
            'to_date' => $to->toDateString(),
            'revenue' => $revenue,
            'expenses' => $expenses,
            'net' => round($revenue - $expenses, 3),
        ];
    }

    protected function topExpenseAccounts(?int $entityId, ?int $costCenterId, Carbon $from, Carbon $to): array
    {
        return DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'jel.account_id')
            ->leftJoin('account_translations as at', function ($join) {
                $join->on('at.account_id', '=', 'a.id')->where('at.locale', '=', app()->getLocale());
            })
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->whereBetween('je.entry_date', [$from->toDateString(), $to->toDateString()])
            ->when($entityId, fn ($q) => $q->where('je.entity_id', $entityId))
            ->when($costCenterId, fn ($q) => $q->where('jel.cost_center_id', $costCenterId))
            ->where('a.account_type', AccountType::EXPENSE->value)
            ->where('je.entry_type', '!=', JournalEntryType::CLOSING->value)
            ->groupBy('a.id', 'a.code', 'at.name')
            ->selectRaw('a.id as account_id, a.code, COALESCE(at.name, a.code) as name, COALESCE(SUM(jel.debit - jel.credit), 0) as amount')
            ->havingRaw('COALESCE(SUM(jel.debit - jel.credit), 0) > 0')
            ->orderByDesc('amount')
            ->limit(10)
            ->get()
            ->map(fn ($row) => ['account_id' => $row->account_id, 'code' => $row->code, 'name' => $row->name, 'amount' => round((float) $row->amount, 3)])
            ->all();
    }

    //==================================================================
    // Shared plumbing (same pattern as the other reports)
    //==================================================================

    public function withIndexChrome(array $data): array
    {
        return array_merge($data, [
            'entities' => app(NewReportsService::class)->entities(),
            'costCenters' => $this->costCenters->all(),
            ...$this->reportPrint->forIndex(),
        ]);
    }

    public function withPrintChrome(array $data, ?int $templateId = null): array
    {
        return array_merge($data, [
            ...$this->reportPrint->forPrint($templateId),
            'filteredCostCenter' => $this->costCenters->find((int) ($data['filters']['cost_center_id'] ?? 0)),
        ]);
    }

    public function supplierOptions(?int $entityId = null): Collection
    {
        return Supplier::query()
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('name')
            ->get();
    }
}
