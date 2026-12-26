<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Services\NewReportsService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports for the modules added on 2026-12-16 (fixed assets, purchases/suppliers,
 * deferred revenue). Each report has a screen, a print view and a real .xlsx export.
 */
class NewReportsController extends Controller
{
    public function __construct(protected NewReportsService $service) {}

    protected function filters(Request $request): array
    {
        $filters = $request->only([
            'entity_id', 'from_date', 'to_date', 'status', 'asset_id',
            'supplier_id', 'payment_type', 'payment_status', 'balance_filter', 'rule_id', 'include_inactive',
        ]);

        if ($request->filled('fiscal_year_id') && (empty($filters['from_date']) || empty($filters['to_date']))) {
            if ($fy = FiscalYear::find((int) $request->input('fiscal_year_id'))) {
                $filters['from_date'] = $filters['from_date'] ?? $fy->start_date->format('Y-m-d');
                $filters['to_date'] = $filters['to_date'] ?? $fy->end_date->format('Y-m-d');
            }
        }

        return $filters;
    }

    //==================================================================
    // 1. Fixed asset register
    //==================================================================

    public function fixedAssetRegister(Request $request): View
    {
        $data = $this->service->getFixedAssetRegisterData($this->filters($request));

        return view('accounting::reports.fixed-asset-register.index', $this->service->withIndexChrome($data));
    }

    public function printFixedAssetRegister(Request $request): View
    {
        $data = $this->service->getFixedAssetRegisterData($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.fixed-asset-register.print', $this->service->withPrintChrome($data, $templateId));
    }

    public function exportFixedAssetRegister(Request $request): StreamedResponse
    {
        $data = $this->service->getFixedAssetRegisterData($this->filters($request));

        $headings = [
            [__('Asset Code'), 'code'],
            [__('Asset Name'), 'name'],
            [__('Status'), 'status'],
            [__('Purchase Date'), 'purchase_date'],
            [__('Cost'), 'cost'],
            [__('Salvage Value'), 'salvage_value'],
            [__('Opening Accumulated Depreciation'), 'opening_accumulated'],
            [__('Accumulated Depreciation'), 'accumulated'],
            [__('Net Book Value'), 'net_book_value'],
            [__('Monthly Depreciation'), 'monthly_depreciation'],
            [__('Due But Not Posted'), 'pending_due'],
            [__('Useful Life (Months)'), 'useful_life_months', 'int'],
        ];

        $rows = array_map(function ($row) {
            $row['status'] = $row['status']?->label() ?? '';

            return $row;
        }, $data['rows']);

        $totals = [
            'name' => __('Total'),
            'cost' => $data['summary']['cost'],
            'accumulated' => $data['summary']['accumulated'],
            'net_book_value' => $data['summary']['net_book_value'],
            'pending_due' => $data['summary']['pending_due'],
        ];

        return $this->service->xlsx('fixed_asset_register_' . now()->format('Y_m_d_His') . '.xlsx', __('Fixed Asset Register'), $headings, $rows, $totals);
    }

    //==================================================================
    // 2. Depreciation schedule
    //==================================================================

    public function depreciationSchedule(Request $request): View
    {
        $data = $this->service->getDepreciationScheduleData($this->filters($request));
        $data['assetOptions'] = $this->service->assetOptions($data['filters']['entity_id']);

        return view('accounting::reports.depreciation-schedule.index', $this->service->withIndexChrome($data));
    }

    public function printDepreciationSchedule(Request $request): View
    {
        $data = $this->service->getDepreciationScheduleData($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.depreciation-schedule.print', $this->service->withPrintChrome($data, $templateId));
    }

    public function exportDepreciationSchedule(Request $request): StreamedResponse
    {
        $data = $this->service->getDepreciationScheduleData($this->filters($request));

        $headings = [
            [__('Period'), 'period_key'],
            [__('Date'), 'date'],
            [__('Asset Code'), 'asset_code'],
            [__('Asset Name'), 'asset_name'],
            [__('Installment'), 'installment', 'text'],
            [__('Depreciation Amount'), 'amount'],
            [__('Accumulated After'), 'accumulated_after'],
            [__('Net Book Value After'), 'net_book_value_after'],
            [__('Status'), 'status'],
            [__('Journal Entry'), 'entry_number'],
        ];

        $rows = array_map(function ($row) {
            $row['installment'] = $row['period_number'] . ' / ' . $row['total_periods'];
            $row['status'] = match ($row['status']) {
                'posted' => __('Posted'),
                'pending' => __('Pending'),
                default => __('Draft'),
            };

            return $row;
        }, $data['rows']);

        $totals = [
            'asset_name' => __('Total'),
            'amount' => $data['summary']['total_amount'],
        ];

        return $this->service->xlsx('depreciation_schedule_' . now()->format('Y_m_d_His') . '.xlsx', __('Depreciation Schedule'), $headings, $rows, $totals);
    }

    //==================================================================
    // 3. Purchases and supplier payables
    //==================================================================

    public function purchasesPayables(Request $request): View
    {
        $data = $this->service->getPurchasesPayablesData($this->filters($request));
        $data['supplierOptions'] = $this->service->supplierOptions($data['filters']['entity_id']);

        return view('accounting::reports.purchases-payables.index', $this->service->withIndexChrome($data));
    }

    public function printPurchasesPayables(Request $request): View
    {
        $data = $this->service->getPurchasesPayablesData($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.purchases-payables.print', $this->service->withPrintChrome($data, $templateId));
    }

    public function exportPurchasesPayables(Request $request): StreamedResponse
    {
        $data = $this->service->getPurchasesPayablesData($this->filters($request));

        $headings = [
            [__('Invoice Number'), 'invoice_number'],
            [__('Supplier Invoice'), 'supplier_invoice_number'],
            [__('Supplier'), 'supplier'],
            [__('Invoice Date'), 'invoice_date'],
            [__('Due Date'), 'due_date'],
            [__('Payment Type'), 'payment_type'],
            [__('Subtotal'), 'subtotal'],
            [__('Discount'), 'discount'],
            [__('Total'), 'total'],
            [__('Paid'), 'paid'],
            [__('Remaining'), 'remaining'],
            [__('Payment Status'), 'payment_status'],
            [__('Journal Entry'), 'entry_number'],
        ];

        $rows = array_map(function ($row) {
            $row['payment_type'] = $row['payment_type'] === 'cash' ? __('Cash') : __('Credit');
            $row['payment_status'] = match ($row['payment_status']) {
                'paid' => __('Paid'),
                'partial' => __('Partially Paid'),
                default => __('Unpaid'),
            };

            return $row;
        }, $data['rows']);

        $totals = [
            'supplier' => __('Total'),
            'subtotal' => $data['summary']['subtotal'],
            'discount' => $data['summary']['discount'],
            'total' => $data['summary']['total'],
            'paid' => $data['summary']['paid'],
            'remaining' => $data['summary']['remaining'],
        ];

        $supplierHeadings = [
            [__('Supplier Code'), 'code'],
            [__('Supplier'), 'supplier'],
            [__('Invoices'), 'invoices_count', 'int'],
            [__('Total'), 'total'],
            [__('Paid'), 'paid'],
            [__('Remaining'), 'remaining'],
        ];

        $supplierRows = array_map(function ($row) {
            $row['code'] = $row['code'] ?: '—';

            return $row;
        }, $data['suppliers']);

        $supplierTotals = [
            'supplier' => __('Total Payables'),
            'invoices_count' => $data['summary']['invoices_count'],
            'total' => $data['summary']['total'],
            'paid' => $data['summary']['paid'],
            'remaining' => $data['summary']['remaining'],
        ];

        return $this->service->xlsx(
            'purchases_and_supplier_payables_' . now()->format('Y_m_d_His') . '.xlsx',
            __('Purchases and Supplier Payables'),
            $headings,
            $rows,
            $totals,
            [[
                'title' => __('Supplier Payables'),
                'headings' => $supplierHeadings,
                'rows' => $supplierRows,
                'totals' => $supplierTotals,
            ]]
        );
    }

    //==================================================================
    // 3b. Suppliers Trial Balance (ميزان الموردين)
    //==================================================================

    public function suppliersTrialBalance(Request $request): View
    {
        $filters = $this->filters($request);
        $data = $this->service->withIndexChrome($this->service->getSuppliersTrialBalanceData($filters));
        $data['supplierOptions'] = $this->service->supplierOptions($filters['entity_id'] ?? null);

        return view('accounting::reports.suppliers-trial-balance.index', $data);
    }

    public function printSuppliersTrialBalance(Request $request): View
    {
        $data = $this->service->withPrintChrome(
            $this->service->getSuppliersTrialBalanceData($this->filters($request)),
            $request->filled('template_id') ? (int) $request->template_id : null
        );

        return view('accounting::reports.suppliers-trial-balance.print', $data);
    }

    public function supplierStatement(Request $request, int $supplier): View
    {
        $filters = array_merge($this->filters($request), [
            'supplier_id'    => $supplier,
            'balance_filter' => 'all',
            'with_lines'     => true,
        ]);
        $data = $this->service->withIndexChrome($this->service->getSuppliersTrialBalanceData($filters));
        $data['row'] = $data['rows'][0] ?? null;
        abort_if(!$data['row'], 404);

        return view('accounting::reports.suppliers-trial-balance.statement', $data);
    }

    public function exportSuppliersTrialBalance(Request $request): StreamedResponse
    {
        $data = $this->service->getSuppliersTrialBalanceData($this->filters($request));

        $headings = [
            [__('Supplier Code'), 'code'],
            [__('Supplier'), 'supplier'],
            [__('عدد الحركات'), 'entries_count', 'int'],
            [__('Opening Debit'), 'opening_debit'],
            [__('Opening Credit'), 'opening_credit'],
            [__('Period Debit (Paid)'), 'period_debit'],
            [__('Period Credit (Purchases)'), 'period_credit'],
            [__('Closing Debit'), 'closing_debit'],
            [__('Closing Credit'), 'closing_credit'],
        ];

        $totals = [
            'supplier'       => __('Total'),
            'entries_count'  => $data['summary']['entries_count'],
            'opening_debit'  => $data['summary']['opening_debit'],
            'opening_credit' => $data['summary']['opening_credit'],
            'period_debit'   => $data['summary']['period_debit'],
            'period_credit'  => $data['summary']['period_credit'],
            'closing_debit'  => $data['summary']['closing_debit'],
            'closing_credit' => $data['summary']['closing_credit'],
        ];

        return $this->service->xlsx(
            'suppliers_trial_balance_' . now()->format('Y_m_d_His') . '.xlsx',
            __('ميزان الموردين'),
            $headings,
            $data['rows'],
            $totals
        );
    }

    //==================================================================
    // 4. Deferred revenue balances
    //==================================================================

    public function deferredRevenue(Request $request): View
    {
        $data = $this->service->getDeferredRevenueData($this->filters($request));
        $data['ruleOptions'] = $this->service->ruleOptions($data['filters']['entity_id']);

        return view('accounting::reports.deferred-revenue.index', $this->service->withIndexChrome($data));
    }

    public function printDeferredRevenue(Request $request): View
    {
        $data = $this->service->getDeferredRevenueData($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.deferred-revenue.print', $this->service->withPrintChrome($data, $templateId));
    }

    public function exportDeferredRevenue(Request $request): StreamedResponse
    {
        $data = $this->service->getDeferredRevenueData($this->filters($request));

        $headings = [
            [__('Rule'), 'name'],
            [__('Deferred Account'), 'deferred_account_code'],
            [__('Revenue Account'), 'revenue_account_code'],
            [__('Installments'), 'installment_months', 'int'],
            [__('Recognised Installments'), 'runs_count', 'int'],
            [__('Remaining Installments'), 'remaining_months', 'int'],
            [__('Original Amount'), 'original_amount'],
            [__('Recognised Amount'), 'recognised_amount'],
            [__('Remaining Balance'), 'balance'],
            [__('Next Recognition'), 'next_amount'],
            [__('Last Recognised'), 'last_recognized_at'],
            [__('Status'), 'status_label'],
        ];

        $rows = array_map(function ($row) {
            $row['deferred_account_code'] = $row['deferred_account']?->code;
            $row['revenue_account_code'] = $row['revenue_account']?->code;
            $row['status_label'] = $row['is_active'] ? __('Active') : __('Inactive');

            return $row;
        }, $data['rows']);

        $totals = [
            'name' => __('Total'),
            'original_amount' => $data['summary']['original_amount'],
            'recognised_amount' => $data['summary']['recognised_amount'],
            'balance' => $data['summary']['balance'],
        ];

        return $this->service->xlsx('deferred_revenue_balances_' . now()->format('Y_m_d_His') . '.xlsx', __('Deferred Revenue Balances'), $headings, $rows, $totals);
    }
}
