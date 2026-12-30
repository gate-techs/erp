<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\FixedAssetStatus;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\DeferredRevenueRule;
use Modules\Accounting\Models\DeferredRevenueRun;
use Modules\Accounting\Models\FixedAsset;
use Modules\Accounting\Models\FixedAssetDepreciation;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\PurchasePayment;
use Modules\Inventory\Models\Supplier;
use Modules\Settings\Models\PrintTemplate;
use Modules\Settings\Models\Setting;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports added on 2026-12-16 for the new modules:
 *   1. Fixed asset register + depreciation schedule
 *   2. Purchases and supplier payables
 *   3. Deferred (advance) revenue balances
 */
class NewReportsService
{
    //==================================================================
    // 1. Fixed assets
    //==================================================================

    public function getFixedAssetRegisterData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $status = $filters['status'] ?? 'all';
        $asOf = $filters['to_date'] ?? now()->toDateString();

        $assets = FixedAsset::query()
            ->with(['assetAccount.translations', 'accumulatedDepreciationAccount.translations', 'costCenter.translations', 'journal.translations'])
            ->where('status', '!=', FixedAssetStatus::DRAFT->value)
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy('asset_code')
            ->get();

        $rows = [];
        $totals = [
            'cost' => 0.0,
            'opening_depreciation' => 0.0,
            'accumulated' => 0.0,
            'net_book_value' => 0.0,
            'depreciation_to_date' => 0.0,
            'disposed_cost' => 0.0,
        ];

        $asOfDate = Carbon::parse($asOf);

        foreach ($assets as $asset) {
            $cost = (float) $asset->purchase_cost;
            $accumulated = (float) $asset->accumulated_depreciation;
            $nbv = round(max(0, $cost - $accumulated), 4);

            // depreciation due up to the reporting date but not processed yet
            $pendingDue = (float) $asset->depreciations()
                ->where('status', 'pending')
                ->whereDate('depreciation_date', '<=', $asOfDate->toDateString())
                ->sum('amount');

            $rows[] = [
                'asset' => $asset,
                'code' => $asset->asset_code,
                'name' => $asset->name,
                'status' => $asset->status,
                'purchase_date' => $asset->purchase_date?->format('Y-m-d'),
                'cost' => round($cost, 3),
                'salvage_value' => round((float) $asset->salvage_value, 3),
                'opening_accumulated' => round((float) $asset->opening_accumulated_depreciation, 3),
                'accumulated' => round($accumulated, 3),
                'net_book_value' => round($nbv, 3),
                'monthly_depreciation' => round((float) ($asset->depreciations()->where('status', 'pending')->orderBy('period_number')->value('amount') ?? 0), 3),
                'pending_due' => round($pendingDue, 3),
                'useful_life_months' => (int) $asset->useful_life_months,
                'account' => $asset->assetAccount,
                'cost_center' => $asset->costCenter,
                'disposal_date' => $asset->disposal_date?->format('Y-m-d'),
                'disposal_amount' => $asset->disposal_amount !== null ? round((float) $asset->disposal_amount, 3) : null,
            ];

            if ($asset->status === FixedAssetStatus::DISPOSED) {
                $totals['disposed_cost'] += $cost;
                continue;
            }

            $totals['cost'] += $cost;
            $totals['opening_depreciation'] += (float) $asset->opening_accumulated_depreciation;
            $totals['accumulated'] += $accumulated;
            $totals['net_book_value'] += $nbv;
            $totals['depreciation_to_date'] += $pendingDue;
        }

        return [
            'rows' => $rows,
            'summary' => [
                'assets_count' => count($rows),
                'active_count' => $assets->where('status', FixedAssetStatus::ACTIVE)->count(),
                'paused_count' => $assets->where('status', FixedAssetStatus::PAUSED)->count(),
                'fully_depreciated_count' => $assets->where('status', FixedAssetStatus::FULLY_DEPRECIATED)->count(),
                'disposed_count' => $assets->where('status', FixedAssetStatus::DISPOSED)->count(),
                'cost' => round($totals['cost'], 3),
                'accumulated' => round($totals['accumulated'], 3),
                'net_book_value' => round($totals['net_book_value'], 3),
                'pending_due' => round($totals['depreciation_to_date'], 3),
                'disposed_cost' => round($totals['disposed_cost'], 3),
            ],
            'filters' => [
                'entity_id' => $entityId,
                'status' => $status,
                'to_date' => $asOf,
            ],
        ];
    }

    public function getDepreciationScheduleData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $fromDate = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate = $filters['to_date'] ?? now()->addYear()->endOfYear()->toDateString();
        $assetId = !empty($filters['asset_id']) ? (int) $filters['asset_id'] : null;
        $status = $filters['status'] ?? 'all';

        $lines = FixedAssetDepreciation::query()
            ->with(['asset.assetAccount.translations', 'journalEntry'])
            ->whereBetween('depreciation_date', [$fromDate, $toDate])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($assetId, fn ($q) => $q->where('fixed_asset_id', $assetId))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy('depreciation_date')
            ->orderBy('fixed_asset_id')
            ->orderBy('period_number')
            ->get();

        $rows = $lines->map(fn (FixedAssetDepreciation $line) => [
            'period_key' => $line->period_key,
            'date' => $line->depreciation_date?->format('Y-m-d'),
            'asset_code' => $line->asset?->asset_code,
            'asset_name' => $line->asset?->name,
            'account' => $line->asset?->assetAccount,
            'period_number' => (int) $line->period_number,
            'total_periods' => (int) ($line->asset?->useful_life_months ?? 0),
            'amount' => round((float) $line->amount, 3),
            'accumulated_after' => round((float) $line->accumulated_after, 3),
            'net_book_value_after' => round((float) $line->net_book_value_after, 3),
            'status' => $line->status,
            'entry_number' => $line->journalEntry?->entry_number,
            'entry_status' => $line->journalEntry?->status,
        ])->all();

        return [
            'rows' => $rows,
            'summary' => [
                'lines_count' => count($rows),
                'total_amount' => round(array_sum(array_column($rows, 'amount')), 3),
                'posted_amount' => round(array_sum(array_map(fn ($r) => $r['status'] === 'posted' ? $r['amount'] : 0, $rows)), 3),
                'pending_amount' => round(array_sum(array_map(fn ($r) => $r['status'] === 'pending' ? $r['amount'] : 0, $rows)), 3),
                'draft_amount' => round(array_sum(array_map(fn ($r) => $r['status'] === 'draft' ? $r['amount'] : 0, $rows)), 3),
            ],
            'filters' => [
                'entity_id' => $entityId,
                'asset_id' => $assetId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'status' => $status,
            ],
        ];
    }

    //==================================================================
    // 2. Purchases and supplier payables
    //==================================================================

    public function getPurchasesPayablesData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $fromDate = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate = $filters['to_date'] ?? now()->toDateString();
        $supplierId = !empty($filters['supplier_id']) ? (int) $filters['supplier_id'] : null;
        $paymentType = $filters['payment_type'] ?? 'all';
        $paymentStatus = $filters['payment_status'] ?? 'all';

        $invoices = PurchaseInvoice::query()
            ->with(['supplier', 'journalEntry', 'warehouse.translations', 'costCenter.translations'])
            ->posted()
            ->whereBetween('invoice_date', [$fromDate, $toDate])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($paymentType !== 'all', fn ($q) => $q->where('payment_type', $paymentType))
            ->when($paymentStatus !== 'all', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();

        $rows = $invoices->map(fn (PurchaseInvoice $invoice) => [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'supplier_invoice_number' => $invoice->supplier_invoice_number,
            'supplier' => $invoice->supplier?->name,
            'supplier_code' => $invoice->supplier?->code,
            'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
            'due_date' => $invoice->due_date?->format('Y-m-d'),
            'payment_type' => $invoice->payment_type,
            'subtotal' => round((float) $invoice->subtotal, 3),
            'discount' => round((float) $invoice->discount_amount, 3),
            'total' => round((float) $invoice->total_amount, 3),
            'paid' => round((float) $invoice->paid_amount, 3),
            'remaining' => round((float) $invoice->remaining_amount, 3),
            'payment_status' => $invoice->payment_status,
            'entry_number' => $invoice->journalEntry?->entry_number,
            'entry_status' => $invoice->journalEntry?->status,
            'warehouse' => $invoice->warehouse?->name,
            'cost_center' => $invoice->costCenter?->name,
            'is_overdue' => $invoice->due_date && (float) $invoice->remaining_amount > 0 && $invoice->due_date->lt(now()->startOfDay()),
        ])->all();

        // per supplier totals (all invoices of the period, regardless of the row filters)
        $supplierQuery = PurchaseInvoice::query()
            ->selectRaw('supplier_id, COUNT(*) as invoices_count, COALESCE(SUM(total_amount),0) as total, COALESCE(SUM(paid_amount),0) as paid')
            ->posted()
            ->whereBetween('invoice_date', [$fromDate, $toDate])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->groupBy('supplier_id')
            ->get();

        $suppliers = Supplier::whereIn('id', $supplierQuery->pluck('supplier_id')->filter())->get()->keyBy('id');

        $supplierRows = $supplierQuery->map(function ($row) use ($suppliers) {
            $total = round((float) $row->total, 3);
            $paid = round((float) $row->paid, 3);

            return [
                'supplier' => $suppliers->get($row->supplier_id)?->name ?? '—',
                'code' => $suppliers->get($row->supplier_id)?->code,
                'invoices_count' => (int) $row->invoices_count,
                'total' => $total,
                'paid' => $paid,
                'remaining' => round($total - $paid, 3),
            ];
        })->sortByDesc('remaining')->values()->all();

        $overdue = collect($rows)->filter(fn ($r) => $r['is_overdue']);

        return [
            'rows' => $rows,
            'suppliers' => $supplierRows,
            'summary' => [
                'invoices_count' => count($rows),
                'subtotal' => round(array_sum(array_column($rows, 'subtotal')), 3),
                'discount' => round(array_sum(array_column($rows, 'discount')), 3),
                'total' => round(array_sum(array_column($rows, 'total')), 3),
                'paid' => round(array_sum(array_column($rows, 'paid')), 3),
                'remaining' => round(array_sum(array_column($rows, 'remaining')), 3),
                'overdue_count' => $overdue->count(),
                'overdue_remaining' => round((float) $overdue->sum('remaining'), 3),
                'suppliers_count' => count($supplierRows),
            ],
            'filters' => [
                'entity_id' => $entityId,
                'supplier_id' => $supplierId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'payment_type' => $paymentType,
                'payment_status' => $paymentStatus,
            ],
        ];
    }

    //==================================================================
    // 2b. Suppliers Trial Balance (ميزان الموردين - من قيود حساب الموردين)
    //==================================================================

    public function getSuppliersTrialBalanceData(array $filters = []): array
    {
        $entityId      = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $supplierId    = !empty($filters['supplier_id']) ? (int) $filters['supplier_id'] : null;
        $fromDate      = $filters['from_date'] ?? now()->startOfYear()->toDateString();
        $toDate        = $filters['to_date'] ?? now()->toDateString();
        $statusFilter  = $filters['status'] ?? 'posted'; // posted | all
        $balanceFilter = $filters['balance_filter'] ?? 'active'; // active | with_balance | all
        $withLines     = !empty($filters['with_lines']); // collect per-line detail (supplier statement)

        // Resolve AP Control Account(s) (حساب الموردين الرئيسي)
        $apAccountIds = DB::table('accounting_posting_rules')
            ->where('rule_key', 'purchase_credit')
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->whereNotNull('credit_account_id')
            ->pluck('credit_account_id')
            ->unique()
            ->values()
            ->all();

        if (empty($apAccountIds)) {
            $apAccountIds = DB::table('accounts')
                ->where('code', '2113111001')
                ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
                ->pluck('id')
                ->all();
        }

        $glAccountCodes = empty($apAccountIds)
            ? []
            : DB::table('accounts')->whereIn('id', $apAccountIds)->pluck('code')->all();

        // Preload suppliers to map partner_id / partner_name -> Supplier record
        $allSuppliers = Supplier::query()
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('name')
            ->get();

        $supplierById   = $allSuppliers->keyBy('id');
        $supplierByCode = [];
        $supplierByName = [];
        foreach ($allSuppliers as $sup) {
            if (!empty($sup->code)) {
                $supplierByCode[mb_strtolower(trim($sup->code))] = $sup;
            }
            if (!empty($sup->name)) {
                $supplierByName[mb_strtolower(trim($sup->name))] = $sup;
            }
        }

        // Fetch all journal_entry_lines on AP Control Account(s) up to toDate
        $lines = empty($apAccountIds)
            ? collect()
            : DB::table('journal_entry_lines as jel')
                ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
                ->whereIn('jel.account_id', $apAccountIds)
                ->whereNull('je.deleted_at')
                ->where('je.entry_date', '<=', $toDate)
                ->when($statusFilter === 'posted', fn ($q) => $q->where('je.status', JournalEntryStatus::POSTED->value))
                ->when($entityId, fn ($q) => $q->where('je.entity_id', $entityId))
                ->select([
                    'jel.partner_id',
                    'jel.partner_name',
                    'jel.debit',
                    'jel.credit',
                    'je.entry_date',
                    'je.id as journal_entry_id',
                    'je.entry_number',
                    'je.reference',
                    'je.narration',
                    'jel.description',
                ])
                ->orderBy('je.entry_date')
                ->orderBy('je.id')
                ->orderBy('jel.id')
                ->get();

        $buckets = [];
        $glTotalDebit  = 0.0;
        $glTotalCredit = 0.0;

        foreach ($lines as $line) {
            $debit  = (float) $line->debit;
            $credit = (float) $line->credit;
            $glTotalDebit  += $debit;
            $glTotalCredit += $credit;

            $rawName = trim((string) ($line->partner_name ?? ''));
            $normKey = mb_strtolower($rawName);

            // Resolve matching Supplier (by partner_id, then exact code/name, then prefix match for truncated codes)
            $matchedSupplier = null;
            if (!empty($line->partner_id) && $supplierById->has((int) $line->partner_id)) {
                $matchedSupplier = $supplierById->get((int) $line->partner_id);
            } elseif ($normKey !== '' && isset($supplierByCode[$normKey])) {
                $matchedSupplier = $supplierByCode[$normKey];
            } elseif ($normKey !== '' && isset($supplierByName[$normKey])) {
                $matchedSupplier = $supplierByName[$normKey];
            } elseif ($normKey !== '' && mb_strlen($normKey) >= 12) {
                $prefix = mb_substr($normKey, 0, 30);
                foreach ($supplierByCode as $codeKey => $sup) {
                    if (str_starts_with($codeKey, $prefix) || str_starts_with($normKey, $codeKey)) {
                        $matchedSupplier = $sup;
                        break;
                    }
                }
            }

            // If user filtered by a specific supplier_id, skip non-matching lines
            if ($supplierId && (!$matchedSupplier || (int) $matchedSupplier->id !== $supplierId)) {
                continue;
            }

            if ($matchedSupplier) {
                $bucketKey   = 'sup:' . $matchedSupplier->id;
                $displayCode = $matchedSupplier->code ?: ('#' . $matchedSupplier->id);
                $displayName = $matchedSupplier->name;
                $resolvedId  = $matchedSupplier->id;
                $phone       = $matchedSupplier->phone ?: '—';
            } else {
                $bucketKey   = 'raw:' . ($normKey !== '' ? $normKey : 'unassigned');
                $displayCode = '—';
                $displayName = $rawName !== '' ? $rawName : __('غير محدد (بدون اسم مورد)');
                $resolvedId  = null;
                $phone       = '—';
            }

            if (!isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [
                    'supplier_id'    => $resolvedId,
                    'code'           => $displayCode,
                    'supplier'       => $displayName,
                    'phone'          => $phone,
                    'entries_count'  => 0,
                    'opening_debit'  => 0.0,
                    'opening_credit' => 0.0,
                    'period_debit'   => 0.0,
                    'period_credit'  => 0.0,
                    'lines'          => [],
                ];
            }

            $entryDate = (string) $line->entry_date;
            if ($entryDate < $fromDate) {
                $buckets[$bucketKey]['opening_debit']  += $debit;
                $buckets[$bucketKey]['opening_credit'] += $credit;
            } else {
                $buckets[$bucketKey]['period_debit']  += $debit;
                $buckets[$bucketKey]['period_credit'] += $credit;
                $buckets[$bucketKey]['entries_count']++;
                if ($withLines) {
                    $buckets[$bucketKey]['lines'][] = [
                        'journal_entry_id' => $line->journal_entry_id,
                        'entry_number'     => $line->entry_number,
                        'entry_date'       => $entryDate,
                        'reference'        => $line->reference,
                        'description'      => $line->description ?: $line->narration,
                        'debit'            => $debit,
                        'credit'           => $credit,
                    ];
                }
            }
        }

        // If balanceFilter === 'all', also include zero-activity suppliers from inventory_suppliers
        if ($balanceFilter === 'all') {
            foreach ($allSuppliers as $sup) {
                if ($supplierId && (int) $sup->id !== $supplierId) {
                    continue;
                }
                $key = 'sup:' . $sup->id;
                if (!isset($buckets[$key])) {
                    $buckets[$key] = [
                        'supplier_id'    => $sup->id,
                        'code'           => $sup->code ?: ('#' . $sup->id),
                        'supplier'       => $sup->name,
                        'phone'          => $sup->phone ?: '—',
                        'entries_count'  => 0,
                        'opening_debit'  => 0.0,
                        'opening_credit' => 0.0,
                        'period_debit'   => 0.0,
                        'period_credit'  => 0.0,
                        'lines'          => [],
                    ];
                }
            }
        }

        $rows = [];
        foreach ($buckets as $b) {
            $openingNet    = round($b['opening_credit'] - $b['opening_debit'], 3);
            $openingDebit  = $openingNet < 0 ? abs($openingNet) : 0.0;
            $openingCredit = $openingNet > 0 ? $openingNet : 0.0;

            $periodDebit   = round($b['period_debit'], 3);
            $periodCredit  = round($b['period_credit'], 3);

            $closingNet    = round($openingNet + $periodCredit - $periodDebit, 3);
            $closingDebit  = $closingNet < 0 ? abs($closingNet) : 0.0;
            $closingCredit = $closingNet > 0 ? $closingNet : 0.0;

            $hasActivity = ($openingDebit > 0 || $openingCredit > 0 || $periodDebit > 0 || $periodCredit > 0 || $closingDebit > 0 || $closingCredit > 0);
            $hasBalance  = ($closingDebit > 0 || $closingCredit > 0);

            if ($balanceFilter === 'active' && !$hasActivity) {
                continue;
            }
            if ($balanceFilter === 'with_balance' && !$hasBalance) {
                continue;
            }

            $rows[] = [
                'supplier_id'    => $b['supplier_id'],
                'code'           => $b['code'],
                'supplier'       => $b['supplier'],
                'phone'          => $b['phone'],
                'entries_count'  => $b['entries_count'],
                'opening_debit'  => $openingDebit,
                'opening_credit' => $openingCredit,
                'period_debit'   => $periodDebit,
                'period_credit'  => $periodCredit,
                'closing_debit'  => $closingDebit,
                'closing_credit' => $closingCredit,
                'net_balance'    => $closingNet,
            ];
            if ($withLines) {
                $running = $openingNet;
                $rows[count($rows) - 1]['lines'] = array_map(function ($l) use (&$running) {
                    $running = round($running + $l['credit'] - $l['debit'], 3);
                    $l['balance'] = $running;
                    return $l;
                }, $b['lines']);
                $rows[count($rows) - 1]['opening_net'] = $openingNet;
            }
        }

        usort($rows, fn ($a, $b) => $b['net_balance'] <=> $a['net_balance']);

        $totals = [
            'suppliers_count' => count($rows),
            'entries_count'   => (int) array_sum(array_column($rows, 'entries_count')),
            'opening_debit'   => round(array_sum(array_column($rows, 'opening_debit')), 3),
            'opening_credit'  => round(array_sum(array_column($rows, 'opening_credit')), 3),
            'period_debit'    => round(array_sum(array_column($rows, 'period_debit')), 3),
            'period_credit'   => round(array_sum(array_column($rows, 'period_credit')), 3),
            'closing_debit'   => round(array_sum(array_column($rows, 'closing_debit')), 3),
            'closing_credit'  => round(array_sum(array_column($rows, 'closing_credit')), 3),
            'net_payable'     => round(array_sum(array_column($rows, 'closing_credit')) - array_sum(array_column($rows, 'closing_debit')), 3),
        ];

        $glBalance = round($glTotalCredit - $glTotalDebit, 3);
        $diff = round($totals['net_payable'] - $glBalance, 3);
        $isReconciled = abs($diff) <= 0.02;
        if ($isReconciled) {
            $diff = 0.0;
        }
        $reconciliation = [
            'account_codes' => $glAccountCodes,
            'subledger_net' => $totals['net_payable'],
            'gl_net'        => $glBalance,
            'difference'    => $diff,
            'is_reconciled' => $isReconciled,
        ];

        return [
            'rows'           => $rows,
            'summary'        => $totals,
            'reconciliation' => $reconciliation,
            'filters'        => [
                'entity_id'      => $entityId,
                'supplier_id'    => $supplierId,
                'from_date'      => $fromDate,
                'to_date'        => $toDate,
                'status'         => $statusFilter,
                'balance_filter' => $balanceFilter,
            ],
        ];
    }

    //==================================================================
    // 3. Deferred (advance) revenue
    //==================================================================

    public function getDeferredRevenueData(array $filters = []): array
    {
        $entityId = !empty($filters['entity_id']) ? (int) $filters['entity_id'] : null;
        $toDate = $filters['to_date'] ?? now()->toDateString();
        $ruleId = !empty($filters['rule_id']) ? (int) $filters['rule_id'] : null;
        $includeInactive = !empty($filters['include_inactive']);

        $rules = DeferredRevenueRule::query()
            ->with(['deferredAccount.translations', 'revenueAccount.translations', 'journal.translations', 'costCenter.translations'])
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->when($ruleId, fn ($q) => $q->where('id', $ruleId))
            ->when(!$includeInactive, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();

        $recognition = app(DeferredRevenueRecognitionService::class);

        $rows = [];
        $totalRecognised = 0.0;
        $totalOriginal = 0.0;
        // The deferred balance is the net credit of the deferred account, so when
        // several rules share one account the balance must be counted once, not per rule.
        $balancesByAccount = [];
        $accountsUsed = [];

        foreach ($rules as $rule) {
            $balance = $rule->deferred_account_id ? $recognition->getAvailableDeferredBalance($rule, Carbon::parse($toDate)) : 0.0;

            $recognised = (float) DeferredRevenueRun::where('rule_id', $rule->id)
                ->whereDate('recognition_date', '<=', $toDate)
                ->whereIn('status', ['posted', 'draft'])
                ->sum('recognized_amount');

            $runs = DeferredRevenueRun::where('rule_id', $rule->id)
                ->whereDate('recognition_date', '<=', $toDate)
                ->whereIn('status', ['posted', 'draft'])
                ->count();

            // The original deferred amount is the balance the rule started from:
            // the first executed installment records it as deferred_balance_before.
            $firstRun = DeferredRevenueRun::where('rule_id', $rule->id)
                ->whereIn('status', ['posted', 'draft'])
                ->orderBy('recognition_date')
                ->orderBy('installment_index')
                ->first();

            $original = round((float) ($firstRun->deferred_balance_before ?? $balance), 4);
            $remainingMonths = max(0, (int) $rule->installment_months - (int) $runs);

            $rows[] = [
                'rule' => $rule,
                'name' => $rule->name,
                'deferred_account' => $rule->deferredAccount,
                'revenue_account' => $rule->revenueAccount,
                'installment_months' => (int) $rule->installment_months,
                'runs_count' => $runs,
                'remaining_months' => $remainingMonths,
                'original_amount' => $original,
                'recognised_amount' => round($recognised, 3),
                'balance' => round($balance, 3),
                'is_active' => (bool) $rule->is_active,
                'last_recognized_at' => $rule->last_recognized_at?->format('Y-m-d'),
                'execution_mode' => $rule->execution_mode,
                'next_amount' => $remainingMonths > 0 ? round($balance / $remainingMonths, 3) : 0.0,
            ];

            if ($rule->deferred_account_id) {
                $balancesByAccount[$rule->deferred_account_id] = round($balance, 4);
                $accountsUsed[$rule->deferred_account_id] = true;
            }
            $totalRecognised += $recognised;
            $totalOriginal += $original;
        }

        return [
            'rows' => $rows,
            'summary' => [
                'rules_count' => count($rows),
                'original_amount' => round($totalOriginal, 3),
                'recognised_amount' => round($totalRecognised, 3),
                'balance' => round(array_sum($balancesByAccount), 3),
                'accounts_count' => count($accountsUsed),
                'shared_accounts' => $this->sharedDeferredAccounts($rows),
            ],
            'filters' => [
                'entity_id' => $entityId,
                'rule_id' => $ruleId,
                'to_date' => $toDate,
                'include_inactive' => $includeInactive,
            ],
        ];
    }

    /**
     * Deferred accounts used by more than one rule in the current result.
     *
     * @return array<int, array{code: string, name: string, rules: int}>
     */
    protected function sharedDeferredAccounts(array $rows): array
    {
        $byAccount = [];

        foreach ($rows as $row) {
            $account = $row['deferred_account'];
            if (!$account) {
                continue;
            }
            $byAccount[$account->id] ??= ['code' => $account->code, 'name' => $account->name, 'rules' => 0];
            $byAccount[$account->id]['rules']++;
        }

        return array_values(array_filter($byAccount, fn ($a) => $a['rules'] > 1));
    }

    //==================================================================
    // Print + export plumbing (same pattern as the other reports)
    //==================================================================

    public function withIndexChrome(array $data): array
    {
        $templates = PrintTemplate::where('is_active', true)->get();

        return array_merge($data, [
            'entities' => $this->entities(),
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

    public function streamCsv(string $filename, array $headings, array $rows): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($headings, $rows) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, $headings);
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Export any report dataset as a styled .xlsx workbook. Uses PhpSpreadsheet,
     * the library the project already ships for the chart-of-accounts export.
     *
     * @param array<int, array{0: string, 1: string}> $headings [label, key]
     * @param array<int, array<string, mixed>>        $rows
     * @param array<int, array{title: string, headings: array, rows: array, totals?: array}> $sections
     *        extra tables written under the first one (e.g. supplier balances under the invoices)
     */
    public function xlsx(string $filename, string $sheetTitle, array $headings, array $rows, array $totals = [], array $sections = []): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheetTitle, $headings, $rows, $totals, $sections) {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(mb_substr($sheetTitle, 0, 31));
            $sheet->setRightToLeft(true);

            $columns = count($headings);
            foreach ($sections as $section) {
                $columns = max($columns, count($section['headings']));
            }
            $lastColumn = $this->columnLetter($columns);

            // title
            $sheet->setCellValue('A1', $sheetTitle);
            $sheet->mergeCells('A1:' . $lastColumn . '1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A1')->getAlignment()->setHorizontal('center')->setVertical('center');
            $sheet->getRowDimension(1)->setRowHeight(26);

            $nextRow = $this->writeBlock($sheet, 2, $headings, $rows, $totals, $lastColumn);

            foreach ($sections as $section) {
                // one empty row between the tables
                $nextRow++;
                $nextRow = $this->writeBlock($sheet, $nextRow, $section['headings'], $section['rows'], $section['totals'] ?? [], $lastColumn, $section['title']);
            }

            // Column widths are computed from the content: the writer's autosize
            // under-measures Arabic text and squeezes names into the next column.
            for ($index = 1; $index <= $columns; $index++) {
                $widest = 8;
                for ($r = 1; $r < $nextRow; $r++) {
                    $value = (string) $sheet->getCell([$index, $r])->getFormattedValue();
                    if ($value === '') {
                        continue;
                    }
                    // Arabic glyphs are wider than the digits the width unit is based on
                    $length = mb_strlen($value) * (preg_match('/[\x{0600}-\x{06FF}]/u', $value) ? 1.35 : 1.05);
                    $widest = max($widest, $length);
                }
                $sheet->getColumnDimension($this->columnLetter($index))->setWidth(min(42, round($widest + 3)));
            }
            $sheet->freezePane('A3');

            // Printing the workbook should not split a wide report over several pages.
            $sheet->getPageSetup()
                ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
                ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
                ->setFitToWidth(1)
                ->setFitToHeight(0);
            $sheet->getPageSetup()->setFitToPage(true);
            $sheet->getPageMargins()->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Write one table (optional section title, header row, rows, totals row) and
     * return the number of the next free row.
     */
    protected function writeBlock($sheet, int $startRow, array $headings, array $rows, array $totals, string $lastColumn, ?string $sectionTitle = null): int
    {
        $row = $startRow;

        if ($sectionTitle !== null) {
            $sheet->setCellValue('A' . $row, $sectionTitle);
            $sheet->mergeCells('A' . $row . ':' . $lastColumn . $row);
            $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(11);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal('center')->setVertical('center');
            $sheet->getStyle('A' . $row)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setRGB('EEF2F7');
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;
        }

        // header row: tall enough for two wrapped Arabic lines
        $headerRow = $row;
        $col = 1;
        foreach ($headings as $heading) {
            $sheet->setCellValueExplicit([$col, $headerRow], $heading[0], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $col++;
        }

        $headerRange = 'A' . $headerRow . ':' . $this->columnLetter(count($headings)) . $headerRow;
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getAlignment()
            ->setWrapText(true)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle($headerRange)->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('DCE6F1');
        $sheet->getStyle($headerRange)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
        $sheet->getRowDimension($headerRow)->setRowHeight(34);

        $row = $headerRow + 1;

        foreach ($rows as $dataRow) {
            $col = 1;
            foreach ($headings as $heading) {
                $value = $dataRow[$heading[1]] ?? null;
                if (is_numeric($value) && ($heading[2] ?? null) !== 'text') {
                    $sheet->setCellValueExplicit([$col, $row], (float) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                    $sheet->getStyle([$col, $row])->getNumberFormat()->setFormatCode(($heading[2] ?? null) === 'int' ? '0' : '#,##0.00');
                    $sheet->getStyle([$col, $row])->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);
                } else {
                    $sheet->setCellValueExplicit([$col, $row], (string) ($value ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->getStyle([$col, $row])->getAlignment()
                        ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT)
                        ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
                        ->setWrapText(true);
                }
                $col++;
            }
            // Arabic glyphs are taller than the default row: leave room for them
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        }

        if (!empty($totals)) {
            $col = 1;
            foreach ($headings as $heading) {
                $value = $totals[$heading[1]] ?? null;
                if (is_numeric($value)) {
                    $sheet->setCellValueExplicit([$col, $row], (float) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                    $sheet->getStyle([$col, $row])->getNumberFormat()->setFormatCode(($heading[2] ?? null) === 'int' ? '0' : '#,##0.00');
                    $sheet->getStyle([$col, $row])->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);
                } else {
                    $sheet->setCellValueExplicit([$col, $row], (string) ($value ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->getStyle([$col, $row])->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                }
                $col++;
            }
            $totalsRange = 'A' . $row . ':' . $this->columnLetter(count($headings)) . $row;
            $sheet->getStyle($totalsRange)->getFont()->setBold(true);
            $sheet->getStyle($totalsRange)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setRGB('F1F5F9');
            $row++;
        }

        return $row;
    }

    protected function columnLetter(int $index): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index);
    }

    public function supplierOptions(?int $entityId = null): Collection
    {
        return Supplier::query()
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('name')
            ->get();
    }

    public function assetOptions(?int $entityId = null): Collection
    {
        return FixedAsset::query()
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('asset_code')
            ->get();
    }

    public function ruleOptions(?int $entityId = null): Collection
    {
        return DeferredRevenueRule::query()
            ->when($entityId, fn ($q) => $q->where('entity_id', $entityId))
            ->orderBy('name')
            ->get();
    }

    public function entities(): Collection
    {
        return \Modules\Accounting\Models\Entity::with('translations')->orderBy('id')->get();
    }
}
