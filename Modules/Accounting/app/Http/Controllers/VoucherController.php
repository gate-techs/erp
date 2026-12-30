<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Accounting\Enums\CostCenterStatus;
use Modules\Accounting\Enums\VoucherType;
use Modules\Accounting\Http\Requests\StoreVoucherRequest;
use Modules\Accounting\Services\CostCenterService;
use Modules\Accounting\Services\NewReportsService;
use Modules\Accounting\Services\ReportPrintService;
use Modules\Accounting\Services\VoucherService;

/** The receipt vouchers and the payment vouchers are the same screens; each has its own controller below this one. */
abstract class VoucherController extends Controller
{
    //--------------------------------------------------
    public function __construct(
        protected VoucherService $service,
        protected CostCenterService $costCenters,
        protected ReportPrintService $printing,
        protected NewReportsService $chrome
    ) {}

    //--------------------------------------------------
    abstract protected function type(): VoucherType;

    //--------------------------------------------------
    /** The page, or its results alone when a filter changes (report-live.js). */
    public function index(Request $request): Response
    {
        $request->validate(['from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date'], 'search' => ['nullable', 'string', 'max:191']]);
        $data = $this->service->list($this->type(), $request->only([
            'entity_id', 'from_date', 'to_date', 'cost_center_id', 'money_account_id', 'kind', 'status', 'search',
        ]), $request->integer('page', 1));
        $data['rows']->withPath(route($this->route('index')))->appends($request->except('page'));

        $view = $request->ajax()
            ? view('accounting::vouchers._results', $data)
            : view('accounting::vouchers.index', $this->chrome->withIndexChrome([
                ...$data,
                ...$this->service->filterOptions($data['filters']['entity_id']),
                'costCenters' => $this->costCenters->getAll(array_filter(['entity_id' => $data['filters']['entity_id']])),
            ]));

        return response($view)->header('Vary', 'X-Requested-With');
    }

    //--------------------------------------------------
    public function create(Request $request): View
    {
        return $this->form($this->service->form($this->type(), $request->only(['entity_id', 'student_id', 'sales_invoice_id'])));
    }

    //--------------------------------------------------
    public function store(StoreVoucherRequest $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    //--------------------------------------------------
    public function edit(int $id): View|RedirectResponse
    {
        $entry = $this->service->draft($this->type(), $id);

        return $entry
            ? $this->form($this->service->form($this->type(), [], $entry))
            : redirect()->route($this->route('show'), $id)->withErrors(__('Only a draft voucher can be changed.'));
    }

    //--------------------------------------------------
    public function update(StoreVoucherRequest $request, int $id): RedirectResponse
    {
        return $this->save($request, $id);
    }

    //--------------------------------------------------
    public function show(int $id): View
    {
        return view('accounting::vouchers.show', [...$this->service->show($this->type(), $id), ...$this->printing->forIndex()]);
    }

    //--------------------------------------------------
    public function print(Request $request, int $id): View
    {
        return view('accounting::vouchers.print', [
            ...$this->service->show($this->type(), $id),
            ...$this->printing->forPrint($request->integer('template_id') ?: null),
        ]);
    }

    //--------------------------------------------------
    public function post(Request $request, int $id): RedirectResponse
    {
        $notOnFees = $this->service->post($this->type(), $id, $request->user()->id);
        $redirect = redirect()->route($this->route('show'), $id)->with('success', __('The voucher was posted.'));

        return $notOnFees > 0
            ? $redirect->with('warning', __('The books have the whole amount, but :amount of it has no open installment on the student fees screen.', ['amount' => number_format($notOnFees, 3)]))
            : $redirect;
    }

    //--------------------------------------------------
    public function reverse(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['entry_date.*' => __('Enter the date.'), 'reason.*' => __('Write the reason.')]);

        $reversal = $this->service->reverse($this->type(), $id, $data['entry_date'], $data['reason'], $request->user()->id);

        return redirect()->route($this->route('show'), $id)->with('success', __('The voucher was reversed by entry :number.', ['number' => $reversal->entry_number]));
    }

    //--------------------------------------------------
    public function destroy(int $id): RedirectResponse
    {
        $this->service->delete($this->type(), $id);

        return redirect()->route($this->route('index'))->with('success', __('The draft was deleted.'));
    }

    //--------------------------------------------------
    /** What is left on the party of the form. */
    public function party(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entity_id' => ['required', 'integer'],
            'party_type' => ['required', 'string'],
            'party_id' => ['required', 'integer'],
        ]);

        return response()->json($this->service->party($this->type(), (int) $data['entity_id'], $data['party_type'], (int) $data['party_id'])
            ?? abort(404));
    }

    //--------------------------------------------------
    public function students(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('q'));

        return response()->json(mb_strlen($search) < 2 ? ['results' => []] : $this->service->searchStudents($search));
    }

    //--------------------------------------------------
    /** Sales invoices with something left; the latest ones before anything is typed. */
    public function salesInvoices(Request $request): JsonResponse
    {
        $data = $request->validate(['entity_id' => ['required', 'integer'], 'q' => ['nullable', 'string', 'max:191']]);

        return response()->json($this->service->searchSalesInvoices((int) $data['entity_id'], trim((string) ($data['q'] ?? ''))));
    }

    //--------------------------------------------------
    protected function save(StoreVoucherRequest $request, ?int $id): RedirectResponse
    {
        $entry = $this->service->save($this->type(), $request->validated(), $id, $request->user()->id);

        return redirect()->route($this->route('show'), $entry->id)->with('success', __('The voucher was saved as a draft. Post it after you review it.'));
    }

    //--------------------------------------------------
    protected function form(array $data): View
    {
        return view('accounting::vouchers.form', [
            ...$data,
            'costCenters' => $data['entity'] ? $this->costCenters->getAll(['entity_id' => $data['entity']->id, 'status' => CostCenterStatus::ACTIVE->value]) : collect(),
        ]);
    }

    //--------------------------------------------------
    protected function route(string $action): string
    {
        return $this->type()->screen() . ".{$action}";
    }
}
