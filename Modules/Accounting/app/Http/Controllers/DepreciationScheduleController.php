<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Modules\Accounting\Http\Requests\DepreciationScheduleRequest;
use Modules\Accounting\Models\FixedAssetDepreciation;
use Modules\Accounting\Services\DepreciationScheduleService;
use Modules\Accounting\Services\NewReportsService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class DepreciationScheduleController extends Controller
{
    //--------------------------------------------------
    public function __construct(
        protected DepreciationScheduleService $service,
        protected NewReportsService $reports
    ) {}

    //--------------------------------------------------
    public function index(DepreciationScheduleRequest $request): View
    {
        $filters = $request->filters();

        return view('accounting::reports.depreciation-schedule.index', $this->reports->withIndexChrome([
            ...$this->service->report($filters),
            'assetOptions' => $this->reports->assetOptions($filters['entity_id']),
        ]));
    }

    //--------------------------------------------------
    /**
     * Installments of the chosen month or asset, a page at a time.
     */
    public function data(DepreciationScheduleRequest $request): JsonResponse
    {
        $lines = $this->service->lines($request->filters());
        $money = fn (string $column) => fn (FixedAssetDepreciation $line) => number_format((float) $line->{$column}, 3);

        return DataTables::eloquent($lines)
            ->filter(fn () => null) // the filters of the report already hold the search
            ->editColumn('depreciation_date', fn (FixedAssetDepreciation $line) => $line->depreciation_date->format('Y-m-d'))
            ->editColumn('period_number', fn (FixedAssetDepreciation $line) => $line->period_number . ' / ' . $line->total_periods)
            ->editColumn('amount', $money('amount'))
            ->editColumn('accumulated_after', $money('accumulated_after'))
            ->editColumn('net_book_value_after', $money('net_book_value_after'))
            ->editColumn('status', fn (FixedAssetDepreciation $line) => view('accounting::reports.depreciation-schedule._status', compact('line'))->render())
            ->rawColumns(['status'])
            ->only(['depreciation_date', 'asset_code', 'asset_name', 'period_number', 'amount', 'accumulated_after', 'net_book_value_after', 'status', 'entry_number'])
            ->make(true);
    }

    //--------------------------------------------------
    public function print(DepreciationScheduleRequest $request): View
    {
        $filters = $request->filters();
        $report = $this->service->report($filters);

        return view('accounting::reports.depreciation-schedule.print', $this->reports->withPrintChrome([
            ...$report,
            'lines' => $report['listsInstallments'] ? $this->service->orderedLines($filters)->get() : collect(),
        ], $request->integer('template_id') ?: null));
    }

    //--------------------------------------------------
    public function export(DepreciationScheduleRequest $request): StreamedResponse
    {
        return $this->reports->streamCsv(
            'depreciation_schedule_' . now()->format('Y_m_d_His') . '.csv',
            $this->service->exportHeadings(),
            $this->service->exportRows($request->filters())
        );
    }
}
