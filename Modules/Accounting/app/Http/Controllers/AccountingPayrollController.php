<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Services\FinancialActionNotifier;
use Modules\Accounting\Services\JournalEntryService;
use Modules\HR\Enums\PayrollStatus;
use Modules\HR\Models\Payroll;
use Modules\HR\Models\PayrollItem;
use Modules\HR\Services\PayrollService;

class AccountingPayrollController extends Controller
{
    public function __construct(
        protected PayrollService $payrollService,
        protected JournalEntryService $journalEntryService
    ) {}

    /**
     * List HR-approved and paid payrolls for Accounting review, approval, and disbursement.
     */
    public function index(): View
    {
        $payrolls = Payroll::with(['branch.translations', 'creator', 'approver', 'payer'])
            ->whereIn('status', [PayrollStatus::APPROVED->value, PayrollStatus::PAID->value])
            ->orderBy('payroll_month', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20);

        return view('accounting::payrolls.index', compact('payrolls'));
    }

    /**
     * Show a single payroll run in Accounting with editable items & journal entry generation modals.
     */
    public function show(int $id): View
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);

        $entities = Entity::where('status', 'active')->with('translations')->orderBy('id')->get();
        $journals = Journal::where('is_active', true)->with('translations')->orderBy('id')->get();
        $accounts = Account::where('is_active', true)
            ->where('allow_posting', true)
            ->with('translations')
            ->orderBy('code')
            ->get();

        return view('accounting::payrolls.show', compact('payroll', 'summary', 'entities', 'journals', 'accounts'));
    }

    /**
     * Dedicated page: Cash & Bank breakdown by Branch and Head Office.
     */
    public function cashBank(int $id): View
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);

        return view('accounting::payrolls.cash-bank', compact('payroll', 'summary'));
    }

    /**
     * Dedicated page: Detailed Payroll Sheet (الكشف التفصيلي).
     */
    public function detailed(Request $request, int $id): View
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);
        $filters = [
            'location'       => $request->query('location', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
        ];
        $items = $this->filterPayrollItems($payroll, $summary['itemMeta'], $filters);

        return view('accounting::payrolls.detailed', compact('payroll', 'summary', 'items', 'filters'));
    }

    /**
     * Dedicated page: Salaries Summary Sheet (كشف إجمالي الرواتب: اسم الموظف - رقمه - الآيبان - صافي الراتب).
     */
    public function summary(Request $request, int $id): View
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);
        $filters = [
            'location'       => $request->query('location', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
        ];
        $items = $this->filterPayrollItems($payroll, $summary['itemMeta'], $filters);

        return view('accounting::payrolls.summary', compact('payroll', 'summary', 'items', 'filters'));
    }

    /**
     * Printable Detailed Payroll Sheet (الكشف التفصيلي للرواتب).
     */
    public function printDetailed(Request $request, int $id): View
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);
        $filters = [
            'location'       => $request->query('location', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
        ];
        $items = $this->filterPayrollItems($payroll, $summary['itemMeta'], $filters);

        return view('accounting::payrolls.print-detailed', compact('payroll', 'summary', 'items', 'filters'));
    }

    /**
     * Export Detailed Payroll Sheet as Excel-compatible CSV (تصدير الكشف التفصيلي).
     */
    public function exportDetailed(Request $request, int $id): StreamedResponse
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);
        $filters = [
            'location'       => $request->query('location', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
        ];
        $items = $this->filterPayrollItems($payroll, $summary['itemMeta'], $filters);
        $meta = $summary['itemMeta'];

        $filename = 'payroll_detailed_' . $payroll->payroll_number . '.csv';

        return response()->streamDownload(function () use ($items, $meta) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                '#',
                __('Employee Code'),
                __('Employee Name'),
                __('Branch / Location'),
                __('Payment Method'),
                __('Bank'),
                __('IBAN'),
                __('Basic Salary'),
                __('Allowances'),
                __('Overtime'),
                __('Rewards'),
                __('Total Gross'),
                __('Total Deductions'),
                __('Net Salary'),
            ]);

            $idx = 1;
            $totBasic = $totAllow = $totOt = $totRew = $totGross = $totDed = $totNet = 0.0;
            foreach ($items as $item) {
                $m = $meta[$item->id];
                $totBasic += (float) $item->basic_salary;
                $totAllow += (float) $item->allowances_amount;
                $totOt    += (float) $item->overtime_amount;
                $totRew   += (float) $item->rewards_amount;
                $totGross += (float) $item->gross_salary;
                $totDed   += (float) $item->total_deductions;
                $totNet   += (float) $item->net_salary;

                fputcsv($out, [
                    $idx++,
                    $m['employee_code'],
                    $m['employee_name'],
                    $m['location_label'],
                    $m['is_cash'] ? __('Cash') : __('Bank'),
                    $item->bank_name ?: ($m['is_cash'] ? __('Cash') : '-'),
                    $m['iban'],
                    number_format((float) $item->basic_salary, 3, '.', ''),
                    number_format((float) $item->allowances_amount, 3, '.', ''),
                    number_format((float) $item->overtime_amount, 3, '.', ''),
                    number_format((float) $item->rewards_amount, 3, '.', ''),
                    number_format((float) $item->gross_salary, 3, '.', ''),
                    number_format((float) $item->total_deductions, 3, '.', ''),
                    number_format((float) $item->net_salary, 3, '.', ''),
                ]);
            }

            fputcsv($out, [
                '',
                '',
                __('Grand Total'),
                '',
                '',
                '',
                '',
                number_format($totBasic, 3, '.', ''),
                number_format($totAllow, 3, '.', ''),
                number_format($totOt, 3, '.', ''),
                number_format($totRew, 3, '.', ''),
                number_format($totGross, 3, '.', ''),
                number_format($totDed, 3, '.', ''),
                number_format($totNet, 3, '.', ''),
            ]);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Printable Salaries Summary Sheet (كشف إجمالي الرواتب: اسم الموظف - رقمه - الآيبان - صافي الراتب).
     */
    public function printSummary(Request $request, int $id): View
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);
        $filters = [
            'location'       => $request->query('location', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
        ];
        $items = $this->filterPayrollItems($payroll, $summary['itemMeta'], $filters);

        return view('accounting::payrolls.print-summary', compact('payroll', 'summary', 'items', 'filters'));
    }

    /**
     * Export Salaries Summary Sheet as Excel-compatible CSV.
     */
    public function exportSummary(Request $request, int $id): StreamedResponse
    {
        $payroll = $this->loadPayrollForAccounting($id);
        $summary = $this->buildAccountingSummary($payroll);
        $filters = [
            'location'       => $request->query('location', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
        ];
        $items = $this->filterPayrollItems($payroll, $summary['itemMeta'], $filters);
        $meta = $summary['itemMeta'];

        $filename = 'payroll_summary_' . $payroll->payroll_number . '.csv';

        return response()->streamDownload(function () use ($items, $meta) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                '#',
                __('Employee Name'),
                app()->getLocale() === 'ar' ? 'رقم التلفون' : __('Phone'),
                __('IBAN'),
                __('Net Salary'),
            ]);

            $idx = 1;
            $totNet = 0.0;
            foreach ($items as $item) {
                $m = $meta[$item->id];
                $totNet += (float) $item->net_salary;

                fputcsv($out, [
                    $idx++,
                    $m['employee_name'],
                    $m['employee_phone'],
                    $m['iban'],
                    number_format((float) $item->net_salary, 3, '.', ''),
                ]);
            }

            fputcsv($out, [
                '',
                __('Grand Total'),
                '',
                '',
                number_format($totNet, 3, '.', ''),
            ]);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function loadPayrollForAccounting(int $id): Payroll
    {
        return Payroll::with([
            'branch.translations',
            'items.employee.translations',
            'items.employee.primaryBranch.translations',
            'items.employee.department.translations',
            'items.employee.jobTitle.translations',
        ])->findOrFail($id);
    }

    protected function isCashItem(PayrollItem $item): bool
    {
        $iban = trim((string) ($item->iban ?? ''));
        if ($iban !== '' && strtoupper($iban) === 'CASH') {
            return true;
        }
        $acc = trim((string) ($item->account_number ?? ''));
        $bank = trim((string) ($item->bank_name ?? ''));

        return $iban === '' && $acc === '' && $bank === '';
    }

    protected function buildAccountingSummary(Payroll $payroll): array
    {
        $locale = app()->getLocale();
        $headOfficeLabel = $locale === 'ar' ? 'الإدارة الرئيسية (Head Office)' : 'Head Office';

        $branches = [];
        $totals = [
            'cash_count'  => 0,
            'cash_total'  => 0.0,
            'bank_count'  => 0,
            'bank_total'  => 0.0,
            'total_count' => 0,
            'total_net'   => 0.0,
        ];
        $itemMeta = [];

        foreach ($payroll->items as $item) {
            $emp = $item->employee;
            $empName = $emp
                ? ($emp->translate($locale)?->name ?? $emp->translate('ar')?->name ?? $emp->translate('en')?->name ?? '-')
                : '-';
            $empCode = $emp?->employee_code ?? '-';
            $empPhone = trim((string) ($emp?->phone ?: $emp?->alternate_phone)) ?: '-';

            $isHeadOffice = (bool) ($emp?->is_head_office) || empty($emp?->primary_branch_id);
            if ($isHeadOffice) {
                $locKey = 'head_office';
                $locLabel = $headOfficeLabel;
            } else {
                $locKey = 'branch_' . $emp->primary_branch_id;
                $locLabel = $emp->primaryBranch?->translate($locale)?->name
                    ?? $emp->primaryBranch?->translate('ar')?->name
                    ?? $emp->primaryBranch?->translate('en')?->name
                    ?? ('Branch #' . $emp->primary_branch_id);
            }

            $isCash = $this->isCashItem($item);
            $net = (float) $item->net_salary;
            $ibanDisplay = $isCash
                ? 'CASH'
                : (trim((string) ($item->iban ?: $item->account_number)) ?: '-');

            if (! isset($branches[$locKey])) {
                $branches[$locKey] = [
                    'key'            => $locKey,
                    'label'          => $locLabel,
                    'is_head_office' => $isHeadOffice,
                    'cash_count'     => 0,
                    'cash_total'     => 0.0,
                    'bank_count'     => 0,
                    'bank_total'     => 0.0,
                    'total_count'    => 0,
                    'total_net'      => 0.0,
                ];
            }

            if ($isCash) {
                $branches[$locKey]['cash_count']++;
                $branches[$locKey]['cash_total'] += $net;
                $totals['cash_count']++;
                $totals['cash_total'] += $net;
            } else {
                $branches[$locKey]['bank_count']++;
                $branches[$locKey]['bank_total'] += $net;
                $totals['bank_count']++;
                $totals['bank_total'] += $net;
            }

            $branches[$locKey]['total_count']++;
            $branches[$locKey]['total_net'] += $net;
            $totals['total_count']++;
            $totals['total_net'] += $net;

            $itemMeta[$item->id] = [
                'is_cash'        => $isCash,
                'location_key'   => $locKey,
                'location_label' => $locLabel,
                'employee_name'  => $empName,
                'employee_code'  => $empCode,
                'employee_phone' => $empPhone,
                'iban'           => $ibanDisplay,
            ];
        }

        // Sort: Head Office first, then branches alphabetically
        uasort($branches, function ($a, $b) {
            if ($a['is_head_office'] !== $b['is_head_office']) {
                return $a['is_head_office'] ? -1 : 1;
            }
            return strcmp($a['label'], $b['label']);
        });

        return [
            'branches' => array_values($branches),
            'totals'   => $totals,
            'itemMeta' => $itemMeta,
        ];
    }

    protected function filterPayrollItems(Payroll $payroll, array $itemMeta, array $filters)
    {
        return $payroll->items->filter(function ($item) use ($itemMeta, $filters) {
            $m = $itemMeta[$item->id] ?? null;
            if (! $m) {
                return false;
            }
            if (($filters['location'] ?? 'all') !== 'all' && $m['location_key'] !== $filters['location']) {
                return false;
            }
            if (($filters['payment_method'] ?? 'all') === 'cash' && ! $m['is_cash']) {
                return false;
            }
            if (($filters['payment_method'] ?? 'all') === 'bank' && $m['is_cash']) {
                return false;
            }
            return true;
        })->values();
    }

    /**
     * Allow Accountant to adjust a payroll item before Accounting Approval / Disbursement.
     */
    public function updateItem(Request $request, int $id, int $itemId): JsonResponse
    {
        $payroll = Payroll::findOrFail($id);

        if ($payroll->status === PayrollStatus::PAID || ! empty($payroll->accounting_approved_at)) {
            return response()->json([
                'success' => false,
                'message' => __('Cannot modify items after accounting approval or disbursement.'),
            ], 422);
        }

        $validated = $request->validate([
            'basic_salary'        => ['required', 'numeric', 'min:0'],
            'allowances_amount'   => ['nullable', 'numeric', 'min:0'],
            'overtime_amount'     => ['nullable', 'numeric', 'min:0'],
            'rewards_amount'      => ['nullable', 'numeric', 'min:0'],
            'other_earnings'      => ['nullable', 'numeric', 'min:0'],
            'absence_deduction'   => ['nullable', 'numeric', 'min:0'],
            'late_deduction'      => ['nullable', 'numeric', 'min:0'],
            'loans_deduction'     => ['nullable', 'numeric', 'min:0'],
            'penalties_deduction' => ['nullable', 'numeric', 'min:0'],
            'insurance_deduction' => ['nullable', 'numeric', 'min:0'],
            'other_deductions'    => ['nullable', 'numeric', 'min:0'],
            'notes'               => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $item = PayrollItem::where('payroll_id', $payroll->id)->findOrFail($itemId);

            $basic = (float) $validated['basic_salary'];
            $allow = (float) ($validated['allowances_amount'] ?? 0);
            $ot    = (float) ($validated['overtime_amount'] ?? 0);
            $rew   = (float) ($validated['rewards_amount'] ?? 0);
            $otherE = (float) ($validated['other_earnings'] ?? 0);
            $gross = round($basic + $allow + $ot + $rew + $otherE, 3);

            $abs   = (float) ($validated['absence_deduction'] ?? 0);
            $late  = (float) ($validated['late_deduction'] ?? 0);
            $loan  = (float) ($validated['loans_deduction'] ?? 0);
            $pen   = (float) ($validated['penalties_deduction'] ?? 0);
            $ins   = (float) ($validated['insurance_deduction'] ?? 0);
            $otherD = (float) ($validated['other_deductions'] ?? 0);
            $totalDed = round($abs + $late + $loan + $pen + $ins + $otherD, 3);
            $net = round(max(0, $gross - $totalDed), 3);

            DB::transaction(function () use ($payroll, $item, $basic, $allow, $ot, $rew, $otherE, $gross, $abs, $late, $loan, $pen, $ins, $otherD, $totalDed, $net, $validated) {
                $item->update([
                    'basic_salary'        => $basic,
                    'allowances_amount'   => $allow,
                    'overtime_amount'     => $ot,
                    'rewards_amount'      => $rew,
                    'other_earnings'      => $otherE,
                    'gross_salary'        => $gross,
                    'absence_deduction'   => $abs,
                    'late_deduction'      => $late,
                    'loans_deduction'     => $loan,
                    'penalties_deduction' => $pen,
                    'insurance_deduction' => $ins,
                    'other_deductions'    => $otherD,
                    'total_deductions'    => $totalDed,
                    'net_salary'          => $net,
                    'notes'               => $validated['notes'] ?? $item->notes,
                ]);

                $totals = $payroll->items()->selectRaw('
                    SUM(basic_salary) as basic,
                    SUM(allowances_amount) as allowances,
                    SUM(overtime_amount) as overtime,
                    SUM(rewards_amount) as rewards,
                    SUM(gross_salary) as gross,
                    SUM(total_deductions) as deductions,
                    SUM(loans_deduction) as loans,
                    SUM(penalties_deduction) as penalties,
                    SUM(absence_deduction) as absence,
                    SUM(net_salary) as net
                ')->first();

                $payroll->update([
                    'total_basic_salary'        => (float) ($totals->basic ?? 0),
                    'total_allowances'          => (float) ($totals->allowances ?? 0),
                    'total_overtime'            => (float) ($totals->overtime ?? 0),
                    'total_rewards'             => (float) ($totals->rewards ?? 0),
                    'total_gross'               => (float) ($totals->gross ?? 0),
                    'total_deductions'          => (float) ($totals->deductions ?? 0),
                    'total_loans_deduction'     => (float) ($totals->loans ?? 0),
                    'total_penalties_deduction' => (float) ($totals->penalties ?? 0),
                    'total_absence_deduction'   => (float) ($totals->absence ?? 0),
                    'total_net'                 => (float) ($totals->net ?? 0),
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => __('Payroll item updated successfully.'),
                'data'    => $item->fresh(),
            ]);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Return payroll back to HR (draft) for corrections.
     */
    public function returnToHr(int $id): RedirectResponse
    {
        $payroll = Payroll::findOrFail($id);

        if ($payroll->status !== PayrollStatus::APPROVED || ! empty($payroll->accounting_approved_at)) {
            return redirect()->back()->with('error', __('Only unapproved HR payrolls can be returned to HR.'));
        }

        $payroll->update([
            'status'      => PayrollStatus::DRAFT->value,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        return redirect()->route('accounting.payrolls.index')->with('success', __('Payroll returned to HR for revision.'));
    }

    /**
     * Accounting Approval: locks the payroll and automatically creates the Accrual Journal Entry.
     */
    public function approve(Request $request, int $id): RedirectResponse
    {
        $payroll = Payroll::findOrFail($id);

        if ($payroll->status !== PayrollStatus::APPROVED || ! empty($payroll->accounting_approved_at)) {
            return redirect()->back()->with('error', __('This payroll is already approved by accounting or invalid.'));
        }

        $validated = $request->validate([
            'entity_id'                 => ['required', 'integer', 'exists:entities,id'],
            'journal_id'                => ['required', 'integer', 'exists:journals,id'],
            'salary_expense_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'payable_account_id'        => ['required', 'integer', 'exists:accounts,id'],
            'loans_account_id'          => ['nullable', 'integer', 'exists:accounts,id'],
            'entry_date'                => ['nullable', 'date'],
        ]);

        try {
            DB::transaction(function () use ($payroll, $validated) {
                $netAmount   = round((float) $payroll->total_net, 3);
                $loansAmount = round((float) $payroll->total_loans_deduction, 3);
                $useLoansLine = $loansAmount > 0 && ! empty($validated['loans_account_id']);
                $debitAmount = $useLoansLine ? round($netAmount + $loansAmount, 3) : $netAmount;

                $lines = [
                    [
                        'account_id'  => (int) $validated['salary_expense_account_id'],
                        'debit'       => $debitAmount,
                        'credit'      => 0,
                        'description' => __('Payroll Accrual Expense - :num (:month)', [
                            'num'   => $payroll->payroll_number,
                            'month' => $payroll->payroll_month,
                        ]),
                    ],
                    [
                        'account_id'  => (int) $validated['payable_account_id'],
                        'debit'       => 0,
                        'credit'      => $netAmount,
                        'description' => __('Accrued Salaries Payable - :num', ['num' => $payroll->payroll_number]),
                    ],
                ];

                if ($useLoansLine) {
                    $lines[] = [
                        'account_id'  => (int) $validated['loans_account_id'],
                        'debit'       => 0,
                        'credit'      => $loansAmount,
                        'description' => __('Employee Loans Recovery - :num', ['num' => $payroll->payroll_number]),
                    ];
                }

                $entry = $this->journalEntryService->create([
                    'entity_id'        => (int) $validated['entity_id'],
                    'journal_id'       => (int) $validated['journal_id'],
                    'entry_date'       => $validated['entry_date'] ?? now()->toDateString(),
                    'reference'        => $payroll->payroll_number,
                    'narration'        => __('Payroll Accrual Entry - :title (:num)', [
                        'title' => $payroll->title,
                        'num'   => $payroll->payroll_number,
                    ]),
                    'post_immediately' => true,
                ], $lines, Auth::id());

                $payroll->update([
                    'accounting_approved_by'   => Auth::id(),
                    'accounting_approved_at'   => now(),
                    'accrual_journal_entry_id' => $entry->id,
                ]);
            });

            app(FinancialActionNotifier::class)->notify(__('اعتماد الرواتب وترحيل قيد الاستحقاق'), [
                'module' => 'accounting',
                'entry_number' => $payroll->payroll_number,
                'amount' => number_format((float) $payroll->total_net, 3),
                'entity_name' => \Modules\Accounting\Models\Entity::find($validated['entity_id'])?->translate(app()->getLocale())?->name,
                'action_date' => now()->format('Y-m-d'),
                'performed_by' => Auth::user()?->name ?? __('System'),
                'url' => route('accounting.payrolls.show', $payroll->id),
                'details' => array_filter([
                    'الشهر' => $payroll->payroll_month,
                    'قيد الاستحقاق' => $entry->entry_number ?? null,
                ]),
            ]);

            return redirect()->route('accounting.payrolls.show', $payroll->id)
                ->with('success', __('Payroll approved by Accounting and Accrual Journal Entry posted automatically.'));
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Disburse Payroll: marks payroll as Paid and automatically creates the Payment Journal Entry.
     */
    public function disburse(Request $request, int $id): RedirectResponse
    {
        $payroll = Payroll::findOrFail($id);

        if ($payroll->status === PayrollStatus::PAID) {
            return redirect()->back()->with('error', __('This payroll is already paid.'));
        }

        $validated = $request->validate([
            'entity_id'          => ['required', 'integer', 'exists:entities,id'],
            'journal_id'         => ['required', 'integer', 'exists:journals,id'],
            'debit_account_id'   => ['required', 'integer', 'exists:accounts,id'],
            'credit_account_id'  => ['required', 'integer', 'exists:accounts,id'],
            'entry_date'         => ['nullable', 'date'],
        ]);

        try {
            DB::transaction(function () use ($payroll, $validated) {
                $netAmount = round((float) $payroll->total_net, 3);

                $lines = [
                    [
                        'account_id'  => (int) $validated['debit_account_id'],
                        'debit'       => $netAmount,
                        'credit'      => 0,
                        'description' => __('Payroll Disbursement - :num (:month)', [
                            'num'   => $payroll->payroll_number,
                            'month' => $payroll->payroll_month,
                        ]),
                    ],
                    [
                        'account_id'  => (int) $validated['credit_account_id'],
                        'debit'       => 0,
                        'credit'      => $netAmount,
                        'description' => __('Salaries Bank/Cash Disbursement - :num', ['num' => $payroll->payroll_number]),
                    ],
                ];

                $entry = $this->journalEntryService->create([
                    'entity_id'        => (int) $validated['entity_id'],
                    'journal_id'       => (int) $validated['journal_id'],
                    'entry_date'       => $validated['entry_date'] ?? now()->toDateString(),
                    'reference'        => $payroll->payroll_number . '-PAY',
                    'narration'        => __('Payroll Payment Entry - :title (:num)', [
                        'title' => $payroll->title,
                        'num'   => $payroll->payroll_number,
                    ]),
                    'post_immediately' => true,
                ], $lines, Auth::id());

                $this->payrollService->disburse($payroll, Auth::id());

                $payroll->update([
                    'accounting_approved_by'   => $payroll->accounting_approved_by ?? Auth::id(),
                    'accounting_approved_at'   => $payroll->accounting_approved_at ?? now(),
                    'payment_journal_entry_id' => $entry->id,
                ]);
            });

            app(FinancialActionNotifier::class)->notify(__('صرف الرواتب'), [
                'module' => 'accounting',
                'entry_number' => $payroll->payroll_number,
                'amount' => number_format((float) $payroll->total_net, 3),
                'entity_name' => \Modules\Accounting\Models\Entity::find($validated['entity_id'])?->translate(app()->getLocale())?->name,
                'action_date' => now()->format('Y-m-d'),
                'performed_by' => Auth::user()?->name ?? __('System'),
                'url' => route('accounting.payrolls.show', $payroll->id),
                'details' => array_filter([
                    'الشهر' => $payroll->payroll_month,
                    'قيد الصرف' => $entry->entry_number ?? null,
                ]),
            ]);

            return redirect()->route('accounting.payrolls.show', $payroll->id)
                ->with('success', __('Payroll disbursed and Payment Journal Entry posted automatically.'));
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
