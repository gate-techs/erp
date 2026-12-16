<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CashAccount;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\ItemStock;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Settings\Models\PrintTemplate;
use Modules\Settings\Models\Setting;

/**
 * Management reports added on 2026-12-16 (fourth batch):
 *   1. Aging of receivables and payables (30 / 60 / 90 / over 90)
 *   2. Item card and stock movement (opening, in, out, closing)
 *   3. Manager dashboard (cash, receivables, payables, month expenses)
 *
 * There is no VAT/tax report and no tax is assumed anywhere in these numbers.
 */
class ManagementReportsService
{
    /** Accounts receivable codes start with this prefix in the standard chart. */
    public const RECEIVABLE_PREFIX = '1104';

    /** Accounts payable codes start with this prefix in the standard chart. */
    public const PAYABLE_PREFIX = '2101';

    //==================================================================
    // 1. Aging
    //==================================================================

    public function getAgingData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $asOf = Carbon::parse($filters['as_of'] ?? now()->toDateString())->startOfDay();
        $type = $filters['type'] ?? 'all';

        $payables = $type === 'receivables' ? ['rows' => [], 'buckets' => $this->emptyBuckets(), 'total' => 0.0] : $this->payablesAging($entityId, $asOf);
        $receivables = $type === 'payables' ? ['rows' => [], 'buckets' => $this->emptyBuckets(), 'total' => 0.0] : $this->receivablesAging($entityId, $asOf);

        return [
            'as_of' => $asOf->toDateString(),
            'payables' => $payables,
            'receivables' => $receivables,
            'reconciliation' => [
                'receivable_ledger' => $this->ledgerBalance($entityId, self::RECEIVABLE_PREFIX, AccountType::ASSET, $asOf),
                'payable_ledger' => -1 * $this->ledgerBalance($entityId, self::PAYABLE_PREFIX, AccountType::LIABILITY, $asOf),
                'payable_documents' => $payables['total'],
                'receivable_documents' => $receivables['total'],
            ],
            'filters' => ['entity_id' => $entityId, 'as_of' => $asOf->toDateString(), 'type' => $type],
        ];
    }

    /**
     * Payables aged by due date, from the purchase invoices themselves.
     */
    protected function payablesAging(?int $entityId, Carbon $asOf): array
    {
        $invoices = PurchaseInvoice::query()
            ->with('supplier')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->whereDate('invoice_date', '<=', $asOf->toDateString())
            ->orderBy('invoice_date')
            ->get()
            ->filter(fn (PurchaseInvoice $invoice) => round((float) $invoice->total_amount - (float) $invoice->paid_amount, 4) > 0);

        $rows = [];
        $buckets = $this->emptyBuckets();

        foreach ($invoices as $invoice) {
            $remaining = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2);
            // ageing runs from the due date; an invoice with no due date ages from its invoice date
            $reference = $invoice->due_date ?: $invoice->invoice_date;
            $days = $reference ? (int) $reference->diffInDays($asOf, false) : 0;
            $bucket = $this->bucketKey($days);

            $rows[] = [
                'document' => $invoice->invoice_number,
                'reference' => $invoice->supplier_invoice_number,
                'party' => $invoice->supplier?->name,
                'party_code' => $invoice->supplier?->code,
                'date' => $invoice->invoice_date?->format('Y-m-d'),
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'total' => round((float) $invoice->total_amount, 2),
                'paid' => round((float) $invoice->paid_amount, 2),
                'remaining' => $remaining,
                'days' => $days,
                'days_label' => $days > 0 ? (string) $days : '—',
                'bucket' => $bucket,
                'invoice_id' => $invoice->id,
            ];

            $buckets[$bucket] += $remaining;
        }

        // one row per supplier with its bucket split
        $suppliers = [];
        foreach ($rows as $row) {
            $key = $row['party_code'] . '|' . $row['party'];
            $suppliers[$key] ??= [
                'party' => $row['party'],
                'party_code' => $row['party_code'],
                'invoices' => 0,
                'remaining' => 0.0,
            ] + $this->emptyBuckets();

            $suppliers[$key]['invoices']++;
            $suppliers[$key]['remaining'] += $row['remaining'];
            $suppliers[$key][$row['bucket']] += $row['remaining'];
        }

        usort($rows, fn ($a, $b) => $b['days'] <=> $a['days']);
        $supplierRows = array_values($suppliers);
        usort($supplierRows, fn ($a, $b) => $b['remaining'] <=> $a['remaining']);

        return [
            'rows' => $rows,
            'suppliers' => $supplierRows,
            'buckets' => $buckets,
            'total' => round(array_sum(array_column($rows, 'remaining')), 2),
            'overdue' => round(array_sum(array_map(fn ($r) => $r['days'] > 0 ? $r['remaining'] : 0, $rows)), 2),
        ];
    }

    /**
     * Receivables aged from the ledger: each debit is an open item, credits settle
     * the oldest items first. There are no customer invoices in the system yet, so
     * the ledger is the only truthful source and the account is the "customer".
     */
    protected function receivablesAging(?int $entityId, Carbon $asOf): array
    {
        $accounts = $this->accountsByPrefix($entityId, self::RECEIVABLE_PREFIX, AccountType::ASSET);

        if ($accounts->isEmpty()) {
            return ['rows' => [], 'accounts' => [], 'buckets' => $this->emptyBuckets(), 'total' => 0.0, 'overdue' => 0.0];
        }

        $lines = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->whereIn('jel.account_id', $accounts->pluck('id')->all())
            ->whereDate('je.entry_date', '<=', $asOf->toDateString())
            ->when($entityId, fn ($q) => $q->where('je.entity_id', $entityId))
            ->orderBy('je.entry_date')
            ->orderBy('jel.id')
            ->selectRaw('jel.account_id, je.entry_date, je.entry_number, jel.debit, jel.credit, jel.description')
            ->get()
            ->groupBy('account_id');

        $rows = [];
        $accountRows = [];
        $buckets = $this->emptyBuckets();

        foreach ($accounts as $account) {
            $open = [];
            foreach ($lines->get($account->id, collect()) as $line) {
                $debit = (float) $line->debit;
                $credit = (float) $line->credit;

                if ($debit > 0) {
                    $open[] = ['date' => Carbon::parse($line->entry_date), 'amount' => $debit, 'entry' => $line->entry_number];
                }

                while ($credit > 0 && !empty($open)) {
                    $settle = min($credit, $open[0]['amount']);
                    $open[0]['amount'] = round($open[0]['amount'] - $settle, 4);
                    $credit = round($credit - $settle, 4);
                    if ($open[0]['amount'] <= 0) {
                        array_shift($open);
                    }
                }
            }

            $accountTotal = 0.0;
            $accountBuckets = $this->emptyBuckets();

            foreach ($open as $item) {
                if ($item['amount'] <= 0) {
                    continue;
                }
                $days = (int) $item['date']->diffInDays($asOf, false);
                $bucket = $this->bucketKey($days);

                $rows[] = [
                    'document' => $item['entry'],
                    'party' => $account->name,
                    'party_code' => $account->code,
                    'date' => $item['date']->toDateString(),
                    'remaining' => round($item['amount'], 2),
                    'days' => $days,
                    'bucket' => $bucket,
                ];

                $accountTotal += $item['amount'];
                $accountBuckets[$bucket] += $item['amount'];
                $buckets[$bucket] += $item['amount'];
            }

            if ($accountTotal > 0) {
                $accountRows[] = array_merge([
                    'party' => $account->name,
                    'party_code' => $account->code,
                    'remaining' => round($accountTotal, 2),
                ], $accountBuckets);
            }
        }

        usort($rows, fn ($a, $b) => $b['days'] <=> $a['days']);
        usort($accountRows, fn ($a, $b) => $b['remaining'] <=> $a['remaining']);

        return [
            'rows' => $rows,
            'accounts' => $accountRows,
            'buckets' => $buckets,
            'total' => round(array_sum(array_column($rows, 'remaining')), 2),
            'overdue' => round(array_sum(array_map(fn ($r) => $r['days'] > 0 ? $r['remaining'] : 0, $rows)), 2),
        ];
    }

    protected function emptyBuckets(): array
    {
        return ['current' => 0.0, 'd1_30' => 0.0, 'd31_60' => 0.0, 'd61_90' => 0.0, 'over_90' => 0.0];
    }

    /** Days past the due date -> bucket key. */
    protected function bucketKey(int $days): string
    {
        return match (true) {
            $days <= 0 => 'current',
            $days <= 30 => 'd1_30',
            $days <= 60 => 'd31_60',
            $days <= 90 => 'd61_90',
            default => 'over_90',
        };
    }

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

    /**
     * Net balance of the posting accounts whose code starts with the prefix.
     */
    protected function ledgerBalance(?int $entityId, string $prefix, AccountType $type, Carbon $asOf): float
    {
        $accountIds = $this->accountsByPrefix($entityId, $prefix, $type)->pluck('id')->all();

        if (empty($accountIds)) {
            return 0.0;
        }

        $totals = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->whereIn('jel.account_id', $accountIds)
            ->whereDate('je.entry_date', '<=', $asOf->toDateString())
            ->when($entityId, fn ($q) => $q->where('je.entity_id', $entityId))
            ->selectRaw('COALESCE(SUM(jel.debit), 0) as total_debit, COALESCE(SUM(jel.credit), 0) as total_credit')
            ->first();

        return round((float) ($totals->total_debit ?? 0) - (float) ($totals->total_credit ?? 0), 2);
    }

    protected function accountsByPrefix(?int $entityId, string $prefix, AccountType $type): Collection
    {
        return Account::query()
            ->with('translations')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->where('account_type', $type->value)
            ->where('is_group', false)
            ->where('code', 'like', $prefix . '%')
            ->orderBy('code')
            ->get();
    }

    //==================================================================
    // 2. Item card / stock movement
    //==================================================================

    public function getItemCardData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $itemId = !empty($filters['item_id']) ? (int) $filters['item_id'] : null;
        $warehouseId = !empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;
        $fromDate = $filters['from_date'] ?? now()->startOfMonth()->toDateString();
        $toDate = $filters['to_date'] ?? now()->toDateString();

        $items = Item::query()
            ->with(['translations', 'category.translations'])
            ->when($itemId, fn ($q) => $q->where('id', $itemId))
            ->orderBy('code')
            ->get();

        $rows = [];
        $movementRows = [];
        $totals = ['opening_qty' => 0.0, 'in_qty' => 0.0, 'out_qty' => 0.0, 'closing_qty' => 0.0, 'in_amount' => 0.0, 'difference' => 0.0];

        foreach ($items as $item) {
            $base = DB::table('inventory_purchase_invoice_items as pii')
                ->join('inventory_purchase_invoices as pi', 'pi.id', '=', 'pii.purchase_invoice_id')
                ->whereNull('pi.deleted_at')
                ->where('pii.item_id', $item->id)
                ->when($entityId, fn ($q) => $q->where('pi.entity_id', $entityId))
                ->when($warehouseId, fn ($q) => $q->where('pii.warehouse_id', $warehouseId));

            $openingQty = (float) (clone $base)->whereDate('pi.invoice_date', '<', $fromDate)->sum('pii.quantity');

            $periodQuery = (clone $base)->whereBetween('pi.invoice_date', [$fromDate, $toDate]);
            $inQty = (float) (clone $periodQuery)->sum('pii.quantity');
            $inAmount = (float) (clone $periodQuery)->sum('pii.line_total');

            $movements = (clone $periodQuery)
                ->join('inventory_suppliers as s', 's.id', '=', 'pi.supplier_id')
                ->leftJoin('warehouses as w', 'w.id', '=', 'pii.warehouse_id')
                ->orderBy('pi.invoice_date')
                ->orderBy('pii.id')
                ->selectRaw('pi.invoice_date, pi.invoice_number, s.name as supplier, pii.quantity, pii.unit_price, pii.line_total, w.id as warehouse_id')
                ->get();

            $running = $openingQty;
            foreach ($movements as $movement) {
                $running += (float) $movement->quantity;
                $movementRows[] = [
                    'item_code' => $item->code,
                    'item_name' => $item->name,
                    'date' => Carbon::parse($movement->invoice_date)->format('Y-m-d'),
                    'document' => $movement->invoice_number,
                    'party' => $movement->supplier,
                    'in_qty' => round((float) $movement->quantity, 4),
                    'out_qty' => 0.0,
                    'unit_price' => round((float) $movement->unit_price, 2),
                    'amount' => round((float) $movement->line_total, 2),
                    'balance_qty' => round($running, 4),
                ];
            }

            // the system has no issue/sales documents yet, so the only outflow is zero
            $outQty = 0.0;
            $closingQty = $openingQty + $inQty - $outQty;

            $recorded = (float) ItemStock::query()
                ->where('item_id', $item->id)
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->sum('quantity');

            $rows[] = [
                'item' => $item,
                'code' => $item->code,
                'name' => $item->name,
                'unit' => $item->unit?->name,
                'opening_qty' => round($openingQty, 4),
                'in_qty' => round($inQty, 4),
                'out_qty' => round($outQty, 4),
                'closing_qty' => round($closingQty, 4),
                'in_amount' => round($inAmount, 2),
                'average_price' => $inQty > 0 ? round($inAmount / $inQty, 4) : 0.0,
                'recorded_qty' => round($recorded, 4),
                'difference' => round($recorded - $closingQty, 4),
            ];

            $totals['opening_qty'] += $openingQty;
            $totals['in_qty'] += $inQty;
            $totals['out_qty'] += $outQty;
            $totals['closing_qty'] += $closingQty;
            $totals['in_amount'] += $inAmount;
            $totals['difference'] += $recorded - $closingQty;
        }

        return [
            'rows' => $rows,
            'movements' => $movementRows,
            'summary' => array_map(fn ($v) => round($v, 2), $totals),
            'filters' => [
                'entity_id' => $entityId,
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
    // 3. Manager dashboard
    //==================================================================

    public function getManagerDashboardData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $asOf = Carbon::parse($filters['as_of'] ?? now()->toDateString())->startOfDay();
        $monthStart = $asOf->copy()->startOfMonth();
        $monthEnd = $asOf->copy()->endOfMonth();

        $cash = $this->cashSnapshot($entityId, $asOf);
        $receivables = $this->ledgerBalance($entityId, self::RECEIVABLE_PREFIX, AccountType::ASSET, $asOf);
        $payables = -1 * $this->ledgerBalance($entityId, self::PAYABLE_PREFIX, AccountType::LIABILITY, $asOf);

        $month = $this->periodTotals($entityId, $monthStart, $monthEnd);
        $year = $this->periodTotals($entityId, $asOf->copy()->startOfYear(), $monthEnd);

        return [
            'as_of' => $asOf->toDateString(),
            'month_label' => $monthStart->translatedFormat('F Y'),
            'cash' => $cash,
            'receivables' => round($receivables, 2),
            'payables' => round($payables, 2),
            'month' => $month,
            'year' => $year,
            'top_expenses' => $this->topExpenseAccounts($entityId, $monthStart, $monthEnd),
            'overdue_payables' => $this->overdueSnapshot($entityId, $asOf),
            'filters' => ['entity_id' => $entityId, 'as_of' => $asOf->toDateString()],
        ];
    }

    protected function cashSnapshot(?int $entityId, Carbon $asOf): array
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
                $balance = $this->ledgerBalanceForAccount($cashAccount->account_id, $asOf);
            }

            $rows[] = [
                'name' => $cashAccount->name,
                'type' => $cashAccount->type instanceof \BackedEnum ? $cashAccount->type->value : (string) $cashAccount->type,
                'account_code' => $cashAccount->account?->code,
                'balance' => round($balance, 2),
            ];
            $total += $balance;
        }

        return ['rows' => $rows, 'total' => round($total, 2)];
    }

    protected function ledgerBalanceForAccount(int $accountId, Carbon $asOf): float
    {
        $totals = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->where('jel.account_id', $accountId)
            ->whereDate('je.entry_date', '<=', $asOf->toDateString())
            ->selectRaw('COALESCE(SUM(jel.debit), 0) as total_debit, COALESCE(SUM(jel.credit), 0) as total_credit')
            ->first();

        return round((float) ($totals->total_debit ?? 0) - (float) ($totals->total_credit ?? 0), 2);
    }

    protected function periodTotals(?int $entityId, Carbon $from, Carbon $to): array
    {
        $rows = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'jel.account_id')
            ->where('je.status', JournalEntryStatus::POSTED->value)
            ->whereNull('je.deleted_at')
            ->whereBetween('je.entry_date', [$from->toDateString(), $to->toDateString()])
            ->when($entityId, fn ($q) => $q->where('je.entity_id', $entityId))
            ->whereIn('a.account_type', [AccountType::INCOME->value, AccountType::EXPENSE->value])
            ->groupBy('a.account_type')
            ->selectRaw('a.account_type, COALESCE(SUM(jel.debit), 0) as total_debit, COALESCE(SUM(jel.credit), 0) as total_credit')
            ->get()
            ->keyBy('account_type');

        $income = $rows->get(AccountType::INCOME->value);
        $expense = $rows->get(AccountType::EXPENSE->value);

        $revenue = round((float) ($income->total_credit ?? 0) - (float) ($income->total_debit ?? 0), 2);
        $expenses = round((float) ($expense->total_debit ?? 0) - (float) ($expense->total_credit ?? 0), 2);

        return [
            'from_date' => $from->toDateString(),
            'to_date' => $to->toDateString(),
            'revenue' => $revenue,
            'expenses' => $expenses,
            'net' => round($revenue - $expenses, 2),
        ];
    }

    protected function topExpenseAccounts(?int $entityId, Carbon $from, Carbon $to): array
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
            ->where('a.account_type', AccountType::EXPENSE->value)
            ->groupBy('a.id', 'a.code', 'at.name')
            ->selectRaw('a.code, COALESCE(at.name, a.code) as name, COALESCE(SUM(jel.debit - jel.credit), 0) as amount')
            ->havingRaw('COALESCE(SUM(jel.debit - jel.credit), 0) > 0')
            ->orderByDesc('amount')
            ->limit(10)
            ->get()
            ->map(fn ($row) => ['code' => $row->code, 'name' => $row->name, 'amount' => round((float) $row->amount, 2)])
            ->all();
    }

    protected function overdueSnapshot(?int $entityId, Carbon $asOf): array
    {
        $invoices = PurchaseInvoice::query()
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->whereDate('invoice_date', '<=', $asOf->toDateString())
            ->get();

        $overdue = 0.0;
        $count = 0;

        foreach ($invoices as $invoice) {
            $remaining = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 4);
            if ($remaining <= 0 || !$invoice->due_date) {
                continue;
            }
            if ($invoice->due_date->lt($asOf)) {
                $overdue += $remaining;
                $count++;
            }
        }

        return ['count' => $count, 'amount' => round($overdue, 2)];
    }

    //==================================================================
    // Shared plumbing (same pattern as the other reports)
    //==================================================================

    public function withIndexChrome(array $data): array
    {
        $templates = PrintTemplate::where('is_active', true)->get();

        return array_merge($data, [
            'entities' => app(NewReportsService::class)->entities(),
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
