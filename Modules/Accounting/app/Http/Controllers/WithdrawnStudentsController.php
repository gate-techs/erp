<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Accounting\Services\NewReportsService;
use Modules\Accounting\Services\RegistrationFormsExportService;
use Modules\Accounting\Services\WithdrawnStudentsService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Withdrawn students, and the approval of the withdrawal requests by finance. */
class WithdrawnStudentsController extends Controller
{
    //--------------------------------------------------
    public function __construct(
        protected WithdrawnStudentsService $service,
        protected RegistrationFormsExportService $exporter,
        protected NewReportsService $chrome
    ) {}

    //--------------------------------------------------
    /** The page, or its results alone when a filter changes (report-live.js). */
    public function index(Request $request): Response
    {
        $data = $this->service->page($this->input($request), $request->integer('page', 1));
        $data['rows']->withPath(route('accounting.reports.students-withdrawn'))->appends($request->except('page'));

        $view = $request->ajax()
            ? view('accounting::reports.students.withdrawn._results', $data)
            : view('accounting::reports.students.withdrawn.index', $this->chrome->withIndexChrome($data));

        return response($view)->header('Vary', 'X-Requested-With');
    }

    //--------------------------------------------------
    public function print(Request $request): View
    {
        return view('accounting::reports.students.withdrawn.print', $this->chrome->withPrintChrome(
            $this->service->report($this->input($request)),
            $request->integer('template_id') ?: null
        ));
    }

    //--------------------------------------------------
    public function export(Request $request): StreamedResponse
    {
        $report = $this->service->report($this->input($request));
        $year = $report['filters']['year'] === WithdrawnStudentsService::ALL_YEARS ? '' : $report['filters']['year'];

        return $this->exporter->downloadSheet($report, trim(__('Students withdrawn') . " {$year}"), trim("withdrawn-students-{$year}", '-'));
    }

    //--------------------------------------------------
    public function approve(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'withdrawal_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], ['withdrawal_date.*' => __('Enter the withdrawal date.')]);

        $this->service->approve($id, $data['withdrawal_date'], $data['note'] ?? null, $request->user()->id);

        return back()->with('success', $data['withdrawal_date'] <= today()->toDateString()
            ? __('The withdrawal was approved and the student is now withdrawn.')
            : __('The withdrawal was approved. The student becomes withdrawn on :date.', ['date' => $data['withdrawal_date']]));
    }

    //--------------------------------------------------
    public function reject(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], ['reason.*' => __('Write the reason of the rejection.')]);

        $this->service->reject($id, $data['reason'], $request->user()->id);

        return back()->with('success', __('The withdrawal request was rejected.'));
    }

    //--------------------------------------------------
    protected function input(Request $request): array
    {
        $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:191'],
        ]);

        return $request->only(['year', 'branch', 'stage', 'status', 'from_date', 'to_date', 'search', 'sort', 'direction', 'per_page']);
    }
}
