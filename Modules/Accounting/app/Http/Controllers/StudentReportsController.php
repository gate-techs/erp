<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Accounting\Services\NewReportsService;
use Modules\Accounting\Services\StudentCollectionReportsService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Student reports, read from the students' receivable account in the books:
 *   1. overdue fees per student, with the days late
 *   2. collections by fee type, daily and monthly
 *   3. balances per student, rolled up per parent
 *   4. collections by payment method
 *   5. students trial balance
 */
class StudentReportsController extends Controller
{
    public function __construct(
        protected StudentCollectionReportsService $service,
        protected NewReportsService $export
    ) {}

    protected function filters(Request $request): array
    {
        return $request->only(['from_date', 'to_date', 'entity_id', 'cost_center_id', 'student', 'balance_filter']);
    }

    //==================================================================
    // 1. Overdue
    //==================================================================

    public function overdue(Request $request): View
    {
        $data = $this->service->overdue($this->filters($request));

        return view('accounting::reports.students.overdue.index', $this->export->withIndexChrome($data));
    }

    public function printOverdue(Request $request): View
    {
        $data = $this->service->overdue($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.students.overdue.print', $this->export->withPrintChrome($data, $templateId));
    }

    public function exportOverdue(Request $request): StreamedResponse
    {
        $data = $this->service->overdue($this->filters($request));

        return $this->export->xlsx(
            'student_overdue_' . $data['as_of'] . '.xlsx',
            __('Student overdue fees'),
            [
                [__('Student code'), 'code', 'text'],
                [__('Student'), 'student', 'text'],
                [__('Parent'), 'parent'],
                [__('Fee'), 'fee_name'],
                [__('Document'), 'document', 'text'],
                [__('Entry Date'), 'due_date', 'text'],
                [__('Days late'), 'days', 'int'],
                [__('Amount'), 'amount'],
            ],
            $data['documents'],
            ['student' => __('Total'), 'amount' => $data['total']],
            [[
                'title' => __('Overdue by student'),
                'headings' => [
                    [__('Student code'), 'code', 'text'],
                    [__('Student'), 'student', 'text'],
                    [__('Parent'), 'parent'],
                    [__('Documents'), 'documents', 'int'],
                    [__('Oldest entry date'), 'oldest_date', 'text'],
                    [__('Max days late'), 'max_days', 'int'],
                    [__('Amount'), 'amount'],
                ],
                'rows' => $data['students'],
                'totals' => ['student' => __('Total'), 'amount' => $data['total']],
            ]]
        );
    }

    //==================================================================
    // 2. Collections by fee type
    //==================================================================

    public function collectionsByFeeType(Request $request): View
    {
        $data = $this->service->collectionsByFeeType($this->filters($request));

        return view('accounting::reports.students.collections-by-fee.index', $this->export->withIndexChrome($data));
    }

    public function printCollectionsByFeeType(Request $request): View
    {
        $data = $this->service->collectionsByFeeType($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.students.collections-by-fee.print', $this->export->withPrintChrome($data, $templateId));
    }

    public function exportCollectionsByFeeType(Request $request): StreamedResponse
    {
        $data = $this->service->collectionsByFeeType($this->filters($request));

        return $this->export->xlsx(
            'collections_by_fee_type_' . $data['filters']['from_date'] . '_' . $data['filters']['to_date'] . '.xlsx',
            __('Collections by fee type'),
            [
                [__('Fee type'), 'fee_name', 'text'],
                [__('Payments'), 'count', 'int'],
                [__('Amount'), 'amount'],
            ],
            $data['types'],
            ['fee_name' => __('Total'), 'amount' => $data['total']],
            [
                [
                    'title' => __('Daily collections'),
                    'headings' => [[__('Date'), 'date', 'text'], [__('Amount'), 'amount']],
                    'rows' => $data['days'],
                    'totals' => ['date' => __('Total'), 'amount' => $data['total']],
                ],
                [
                    'title' => __('Monthly collections'),
                    'headings' => [[__('Month'), 'month', 'text'], [__('Amount'), 'amount']],
                    'rows' => $data['months'],
                    'totals' => ['month' => __('Total'), 'amount' => $data['total']],
                ],
            ]
        );
    }

    //==================================================================
    // 3. Balances
    //==================================================================

    public function balances(Request $request): View
    {
        $data = $this->service->balances($this->filters($request));

        return view('accounting::reports.students.balances.index', $this->export->withIndexChrome($data));
    }

    public function printBalances(Request $request): View
    {
        $data = $this->service->balances($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.students.balances.print', $this->export->withPrintChrome($data, $templateId));
    }

    public function exportBalances(Request $request): StreamedResponse
    {
        $data = $this->service->balances($this->filters($request));

        return $this->export->xlsx(
            'student_balances_' . now()->format('Ymd_His') . '.xlsx',
            __('Student and parent balances'),
            [
                [__('Student code'), 'code', 'text'],
                [__('Student'), 'student', 'text'],
                [__('Parent'), 'parent'],
                [__('Cost Center'), 'cost_center'],
                [__('Fees charged'), 'expected'],
                [__('Paid and settled'), 'paid'],
                [__('Remaining'), 'remaining'],
            ],
            $data['students'],
            ['student' => __('Total'), 'expected' => $data['expected_total'], 'paid' => $data['paid_total'], 'remaining' => $data['remaining_total']],
            [[
                'title' => __('Balances per parent'),
                'headings' => [
                    [__('Parent'), 'parent'],
                    [__('Students'), 'students', 'int'],
                    [__('Fees charged'), 'expected'],
                    [__('Paid and settled'), 'paid'],
                    [__('Remaining'), 'remaining'],
                ],
                'rows' => $data['parents'],
                'totals' => ['parent' => __('Total'), 'expected' => $data['expected_total'], 'paid' => $data['paid_total'], 'remaining' => $data['remaining_total']],
            ]]
        );
    }

    //==================================================================
    // 4. By payment method
    //==================================================================

    public function byPaymentMethod(Request $request): View
    {
        $data = $this->service->byPaymentMethod($this->filters($request));

        return view('accounting::reports.students.by-payment-method.index', $this->export->withIndexChrome($data));
    }

    public function printByPaymentMethod(Request $request): View
    {
        $data = $this->service->byPaymentMethod($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.students.by-payment-method.print', $this->export->withPrintChrome($data, $templateId));
    }

    public function exportByPaymentMethod(Request $request): StreamedResponse
    {
        $data = $this->service->byPaymentMethod($this->filters($request));

        return $this->export->xlsx(
            'collections_by_method_' . $data['filters']['from_date'] . '_' . $data['filters']['to_date'] . '.xlsx',
            __('Collections by payment method'),
            [
                [__('Payment method'), 'method', 'text'],
                [__('Payments'), 'count', 'int'],
                [__('Amount'), 'amount'],
            ],
            $data['methods'],
            ['method' => __('Total'), 'amount' => $data['total']],
            [[
                'title' => __('Settled without money'),
                'headings' => [
                    [__('Account'), 'method', 'text'],
                    [__('Entries'), 'count', 'int'],
                    [__('Amount'), 'amount'],
                ],
                'rows' => $data['settlements'],
                'totals' => ['method' => __('Total'), 'amount' => $data['settlements_total']],
            ]]
        );
    }

    //==================================================================
    // 5. Students Trial Balance (ميزان الطلاب)
    //==================================================================

    public function trialBalance(Request $request): View
    {
        $data = $this->service->trialBalance($this->filters($request));

        return view('accounting::reports.students.trial-balance.index', $this->export->withIndexChrome($data));
    }

    public function printTrialBalance(Request $request): View
    {
        $data = $this->service->trialBalance($this->filters($request));
        $templateId = $request->filled('template_id') ? (int) $request->get('template_id') : null;

        return view('accounting::reports.students.trial-balance.print', $this->export->withPrintChrome($data, $templateId));
    }

    public function exportTrialBalance(Request $request): StreamedResponse
    {
        $data = $this->service->trialBalance($this->filters($request));

        return $this->export->xlsx(
            'students_trial_balance_' . now()->format('Y_m_d_His') . '.xlsx',
            __('ميزان الطلاب'),
            [
                [__('Student code'), 'code', 'text'],
                [__('Student'), 'student', 'text'],
                [__('Parent'), 'parent'],
                [__('Cost Center'), 'cost_center'],
                [__('Documents'), 'documents_count', 'int'],
                [__('Opening Debit'), 'opening_debit'],
                [__('Opening Credit'), 'opening_credit'],
                [__('Period Debit (Fees)'), 'period_debit'],
                [__('Period Credit (Paid)'), 'period_credit'],
                [__('Closing Debit'), 'closing_debit'],
                [__('Closing Credit'), 'closing_credit'],
            ],
            $data['rows'],
            [
                'student'         => __('Total'),
                'documents_count' => $data['summary']['documents_count'],
                'opening_debit'   => $data['summary']['opening_debit'],
                'opening_credit'  => $data['summary']['opening_credit'],
                'period_debit'    => $data['summary']['period_debit'],
                'period_credit'   => $data['summary']['period_credit'],
                'closing_debit'   => $data['summary']['closing_debit'],
                'closing_credit'  => $data['summary']['closing_credit'],
            ]
        );
    }
}
