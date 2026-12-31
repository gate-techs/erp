<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Services\AgingService;
use Modules\Accounting\Services\ManagementReportsService;
use Modules\Accounting\Services\NewReportsService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Management reports added on 2026-12-16:
 *   - aging of receivables and payables (30 / 60 / 90 / over 90)
 *   - item card and stock movement
 *   - manager dashboard (cash, receivables, payables, month expenses)
 *
 * No VAT/tax report and no tax is assumed in any figure.
 */
class ManagementReportsController extends Controller
{
    public function __construct(
        protected ManagementReportsService $service,
        protected AgingService $aging,
        protected NewReportsService $export
    ) {}

    protected function filters(Request $request): array
    {
        $filters = $request->only(['entity_id', 'cost_center_id', 'as_of', 'type', 'item_id', 'warehouse_id', 'from_date', 'to_date']);

        if ($request->filled('fiscal_year_id')) {
            if ($fy = FiscalYear::find((int) $request->input('fiscal_year_id'))) {
                $filters['from_date'] = $filters['from_date'] ?? $fy->start_date->format('Y-m-d');
                $filters['to_date'] = $filters['to_date'] ?? $fy->end_date->format('Y-m-d');
                $filters['as_of'] = $filters['as_of'] ?? $fy->end_date->format('Y-m-d');
            }
        }

        return $filters;
    }

    //==================================================================
    // 1. Aging
    //==================================================================

    public function aging(Request $request): View
    {
        $data = $this->aging->report($this->filters($request));

        return view('accounting::reports.aging.index', $this->service->withIndexChrome($data));
    }

    public function printAging(Request $request): View
    {
        $data = $this->aging->report($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.aging.print', $this->service->withPrintChrome($data, $templateId));
    }

    public function exportAging(Request $request): StreamedResponse
    {
        $data = $this->aging->report($this->filters($request));
        $asOf = ' — ' . __('as of') . ' ' . $data['as_of'];
        $summary = [];
        $sections = [];

        $partyHeadings = [[__('Code'), 'party_code', 'text'], [__('Party'), 'party'], [__('Type'), 'party_type']];
        foreach (AgingService::columnLabels() as $key => $label) {
            $partyHeadings[] = [$label, $key];
        }
        $partyHeadings[] = [__('Total'), 'balance'];

        $titles = [
            'receivables' => [__('Receivables'), __('Receivables by customer')],
            'payables' => [__('Payables'), __('Payables by supplier')],
        ];

        foreach ($titles as $name => [$label, $title]) {
            if (! $side = $data[$name]) {
                continue;
            }

            $summary[] = ['label' => $label, 'amount' => $side['total']];
            foreach ($side['accounts'] as $account) {
                $summary[] = ['label' => "{$account->code} {$account->name}", 'amount' => $account->balance];
            }
            $summary[] = ['label' => __('Difference'), 'amount' => $side['difference']];

            if ($side['parties']) {
                $sections[] = [
                    'title' => $title . $asOf,
                    'headings' => $partyHeadings,
                    'rows' => $side['parties'],
                    'totals' => ['party' => __('Total'), ...$side['totals']],
                ];
            }
        }

        // the document-level detail goes last so the summary reads first
        if (! empty($data['payables']['documents'])) {
            $sections[] = [
                'title' => __('Payables documents'),
                'headings' => [
                    [__('Document'), 'document', 'text'],
                    [__('Party'), 'party'],
                    [__('Date'), 'date'],
                    [__('Due Date'), 'due_date'],
                    [__('Total'), 'total'],
                    [__('Paid'), 'paid'],
                    [__('Remaining'), 'remaining'],
                    [__('Days Overdue'), 'days_label', 'int'],
                ],
                'rows' => $data['payables']['documents'],
                'totals' => ['party' => __('Total'), 'remaining' => array_sum(array_column($data['payables']['documents'], 'remaining'))],
            ];
        }

        return $this->export->xlsx(
            'aging_' . $data['as_of'] . '_' . now()->format('His') . '.xlsx',
            __('Aging of Receivables and Payables'),
            [[__('Item'), 'label'], [__('Amount'), 'amount']],
            $summary,
            ['label' => __('As of') . ' ' . $data['as_of']],
            $sections
        );
    }

    //==================================================================
    // 2. Item card
    //==================================================================

    public function itemCard(Request $request): View
    {
        $data = $this->service->getItemCardData($this->filters($request));
        $data['itemOptions'] = $this->service->itemOptions();
        $data['warehouseOptions'] = $this->service->warehouseOptions($data['filters']['entity_id']);

        return view('accounting::reports.item-card.index', $this->service->withIndexChrome($data));
    }

    public function printItemCard(Request $request): View
    {
        $data = $this->service->getItemCardData($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.item-card.print', $this->service->withPrintChrome($data, $templateId));
    }

    public function exportItemCard(Request $request): StreamedResponse
    {
        $data = $this->service->getItemCardData($this->filters($request));

        $headings = [
            [__('Item Code'), 'code', 'text'],
            [__('Item Name'), 'name'],
            [__('Opening Balance'), 'opening_qty'],
            [__('In'), 'in_qty'],
            [__('Out'), 'out_qty'],
            [__('Closing Balance'), 'closing_qty'],
            [__('In Value'), 'in_amount'],
            [__('Average Price'), 'average_price'],
            [__('Recorded Stock'), 'recorded_qty'],
            [__('Difference'), 'difference'],
        ];

        $totals = [
            'name' => __('Total'),
            'opening_qty' => $data['summary']['opening_qty'],
            'in_qty' => $data['summary']['in_qty'],
            'out_qty' => $data['summary']['out_qty'],
            'closing_qty' => $data['summary']['closing_qty'],
            'in_amount' => $data['summary']['in_amount'],
            'difference' => $data['filters']['cost_center_id'] ? null : $data['summary']['difference'],
        ];

        $movementHeadings = [
            [__('Item Code'), 'item_code', 'text'],
            [__('Date'), 'date'],
            [__('Document'), 'document'],
            [__('Details'), 'party'],
            [__('In'), 'in_qty'],
            [__('Out'), 'out_qty'],
            [__('Unit Price'), 'unit_price'],
            [__('Amount'), 'amount'],
            [__('Balance'), 'balance_qty'],
        ];

        return $this->export->xlsx(
            'item_card_' . $data['filters']['from_date'] . '_' . $data['filters']['to_date'] . '.xlsx',
            __('Item Card and Stock Movement'),
            $headings,
            $data['rows'],
            $totals,
            [[
                'title' => __('Movements') . ' (' . $data['filters']['from_date'] . ' - ' . $data['filters']['to_date'] . ')',
                'headings' => $movementHeadings,
                'rows' => $data['movements'],
                'totals' => [],
            ]]
        );
    }

    //==================================================================
    // 3. Manager dashboard
    //==================================================================

    public function managerDashboard(Request $request): View
    {
        $data = $this->service->getManagerDashboardData($this->filters($request));

        return view('accounting::reports.manager-dashboard.index', $this->service->withIndexChrome($data));
    }

    public function printManagerDashboard(Request $request): View
    {
        $data = $this->service->getManagerDashboardData($this->filters($request));

        return view('accounting::reports.manager-dashboard.print', $this->service->withPrintChrome($data, $request->integer('template_id') ?: null));
    }

    public function exportManagerDashboard(Request $request): StreamedResponse
    {
        $data = $this->service->getManagerDashboardData($this->filters($request));

        $kpiHeadings = [[__('Indicator'), 'label'], [__('Amount'), 'amount']];
        $kpiRows = [
            ['label' => __('Cash and banks'), 'amount' => $data['cash']['total']],
            ['label' => __('Receivables'), 'amount' => $data['receivables']],
            ['label' => __('Payables'), 'amount' => $data['payables']],
            ['label' => __('Overdue payables'), 'amount' => $data['overdue_payables']['amount']],
            ['label' => __('Revenue this month') . ' (' . $data['month_label'] . ')', 'amount' => $data['month']['revenue']],
            ['label' => __('Expenses this month') . ' (' . $data['month_label'] . ')', 'amount' => $data['month']['expenses']],
            ['label' => __('Net this month'), 'amount' => $data['month']['net']],
            ['label' => __('Revenue this year'), 'amount' => $data['year']['revenue']],
            ['label' => __('Expenses this year'), 'amount' => $data['year']['expenses']],
            ['label' => __('Net this year'), 'amount' => $data['year']['net']],
        ];

        return $this->export->xlsx(
            'manager_dashboard_' . $data['as_of'] . '.xlsx',
            __('Manager Dashboard'),
            $kpiHeadings,
            $kpiRows,
            ['label' => __('As of') . ' ' . $data['as_of']],
            [
                [
                    'title' => __('Cash and banks'),
                    'headings' => [[__('Account'), 'name'], [__('Type'), 'type'], [__('Account Code'), 'account_code', 'text'], [__('Balance'), 'balance']],
                    'rows' => array_map(function ($row) {
                        $row['type'] = $row['type'] === 'cash' ? __('Cash') : __('Bank');

                        return $row;
                    }, $data['cash']['rows']),
                    'totals' => ['name' => __('Total'), 'balance' => $data['cash']['total']],
                ],
                [
                    'title' => __('Top expense accounts this month'),
                    'headings' => [[__('Account Code'), 'code', 'text'], [__('Account'), 'name'], [__('Amount'), 'amount']],
                    'rows' => $data['top_expenses'],
                    'totals' => ['name' => __('Total'), 'amount' => $data['month']['expenses']],
                ],
            ]
        );
    }
}
