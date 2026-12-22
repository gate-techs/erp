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
        $payroll = Payroll::with([
            'branch.translations',
            'items.employee.translations',
            'items.employee.department.translations',
            'items.employee.jobTitle.translations',
        ])->findOrFail($id);

        $entities = Entity::where('is_active', true)->orderBy('id')->get();
        $journals = Journal::where('is_active', true)->orderBy('id')->get();
        $accounts = Account::where('is_active', true)
            ->where('allow_posting', true)
            ->with('translations')
            ->orderBy('code')
            ->get();

        return view('accounting::payrolls.show', compact('payroll', 'entities', 'journals', 'accounts'));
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
            'entity_id'                 => ['required', 'integer', 'exists:accounting_entities,id'],
            'journal_id'                => ['required', 'integer', 'exists:accounting_journals,id'],
            'salary_expense_account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'payable_account_id'        => ['required', 'integer', 'exists:accounting_accounts,id'],
            'loans_account_id'          => ['nullable', 'integer', 'exists:accounting_accounts,id'],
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
            'entity_id'          => ['required', 'integer', 'exists:accounting_entities,id'],
            'journal_id'         => ['required', 'integer', 'exists:accounting_journals,id'],
            'debit_account_id'   => ['required', 'integer', 'exists:accounting_accounts,id'],
            'credit_account_id'  => ['required', 'integer', 'exists:accounting_accounts,id'],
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
