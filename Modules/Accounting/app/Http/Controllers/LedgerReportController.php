<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Accounting\Http\Requests\SaveReportLayoutRequest;
use Modules\Accounting\Services\LedgerReportService;
use Modules\Accounting\Services\ReportLayoutService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * General ledger and account statement. When a filter changes, their pages ask for the results alone.
 */
class LedgerReportController extends Controller
{
    private const FILTERS = [
        'entity_id',
        'account_id',
        'account_set',
        'journal_id',
        'cost_center_id',
        'party_type',
        'party',
        'from_date',
        'to_date',
        'status',
        'search',
        'group_by',
        'group',
        'expand',
    ];

    //--------------------------------------------------
    public function __construct(
        protected LedgerReportService $service,
        protected ReportLayoutService $layouts
    ) {}

    //--------------------------------------------------
    public function generalLedger(Request $request): View|Response
    {
        $filters = $request->only(self::FILTERS);

        return $this->report($request, LedgerReportService::GENERAL_LEDGER, $this->service->generalLedger($filters, $this->pageOf($request)));
    }

    //--------------------------------------------------
    public function printGeneralLedger(Request $request): View
    {
        $results = $this->service->generalLedger($request->only(self::FILTERS), isWhole: true);

        return view('accounting::reports.general-ledger.print', $this->service->printed($results, $request->integer('template_id') ?: null));
    }

    //--------------------------------------------------
    public function exportGeneralLedger(Request $request): StreamedResponse
    {
        return $this->service->exportGeneralLedger($request->only(self::FILTERS));
    }

    //--------------------------------------------------
    public function accountStatement(Request $request): View|Response
    {
        $filters = $request->only(self::FILTERS);

        return $this->report($request, LedgerReportService::ACCOUNT_STATEMENT, $this->service->statement($filters, $this->pageOf($request)));
    }

    //--------------------------------------------------
    public function printAccountStatement(Request $request): View
    {
        $results = $this->service->statement($request->only(self::FILTERS), isWhole: true);

        return view('accounting::reports.account-statement.print', $this->service->printed($results, $request->integer('template_id') ?: null));
    }

    //--------------------------------------------------
    public function exportAccountStatement(Request $request): StreamedResponse
    {
        return $this->service->exportStatement($request->only(self::FILTERS));
    }

    //--------------------------------------------------
    /**
     * Parties for the filter, as select2 reads them.
     */
    public function parties(Request $request): JsonResponse
    {
        return response()->json($this->service->parties(
            $request->input('party_type'),
            trim((string) $request->input('q')),
            $request->integer('entity_id') ?: null,
            $this->pageOf($request)
        ));
    }

    //--------------------------------------------------
    public function saveLayout(SaveReportLayoutRequest $request, string $report): JsonResponse
    {
        $this->layouts->save($report, $request->validated());

        return response()->json(['success' => true]);
    }

    //--------------------------------------------------
    public function resetLayout(string $report): JsonResponse
    {
        $this->layouts->reset($report);

        return response()->json(['success' => true, 'layout' => $this->layouts->layout($report)]);
    }

    //--------------------------------------------------
    private function report(Request $request, string $report, array $results): View|Response
    {
        if ($request->ajax()) {
            return response()
                ->view("accounting::reports.{$report}._results", $results)
                ->header('Vary', 'X-Requested-With');
        }

        return view("accounting::reports.{$report}.index", [...$results, ...$this->service->page($report, $results['filters'])]);
    }

    //--------------------------------------------------
    private function pageOf(Request $request): int
    {
        return max(1, $request->integer('page', 1));
    }
}
