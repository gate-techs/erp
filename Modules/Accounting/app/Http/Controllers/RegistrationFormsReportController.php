<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Accounting\Services\NewReportsService;
use Modules\Accounting\Services\RegistrationFormsExportService;
use Modules\Accounting\Services\RegistrationFormsReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RegistrationFormsReportController extends Controller
{
    //--------------------------------------------------
    public function __construct(
        protected RegistrationFormsReportService $service,
        protected RegistrationFormsExportService $exporter,
        protected NewReportsService $chrome
    ) {}

    //--------------------------------------------------
    /**
     * The page, or its results alone when a filter changes (report-live.js).
     */
    public function index(Request $request): Response
    {
        $data = $this->service->page($this->input($request), $request->integer('page', 1));
        $data['rows']->withPath(route('accounting.reports.registration-forms'))->appends($request->except('page'));

        $view = $request->ajax()
            ? view('accounting::reports.registration-forms._results', $data)
            : view('accounting::reports.registration-forms.index', $this->chrome->withIndexChrome([...$data, ...$this->service->options()]));

        return response($view)->header('Vary', 'X-Requested-With');
    }

    //--------------------------------------------------
    public function print(Request $request): View
    {
        return view('accounting::reports.registration-forms.print', $this->chrome->withPrintChrome(
            [...$this->service->report($this->input($request)), ...$this->service->options()],
            $request->integer('template_id') ?: null
        ));
    }

    //--------------------------------------------------
    public function export(Request $request): StreamedResponse
    {
        return $this->exporter->download($this->service->report($this->input($request)), $request->boolean('by_branch'));
    }

    //--------------------------------------------------
    protected function input(Request $request): array
    {
        $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:191'],
        ]);

        return $request->only([
            'year', 'cost_center_id', 'stage', 'fee_type', 'status', 'from_date', 'to_date',
            'show_student', 'show_parents', 'search', 'sort', 'direction', 'per_page',
        ]);
    }
}
