<?php

namespace Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\HR\Models\DeductionApproval;
use Modules\HR\Services\PayrollReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollReportController extends Controller
{
    public function __construct(
        protected PayrollReportService $reportService
    ) {}

    /**
     * Display the interactive Payroll & Compensation reports.
     */
    public function index(Request $request)
    {
        $this->authorizePermission('hr.reports.payrolls.view');

        $data = $this->reportService->getReportData(
            $request->all(),
            (int) $request->input('per_page', 25)
        );

        return view('hr::reports.payrolls.index', $data);
    }

    /**
     * Display the Detailed Deductions & Penalties report under Payroll reports.
     */
    public function deductionsPenalties(Request $request)
    {
        $this->authorizePermission('hr.reports.payrolls.view');

        $filters = array_merge($request->all(), [
            'report_type' => 'deductions_penalties',
        ]);

        $data = $this->reportService->getReportData(
            $filters,
            (int) $request->input('per_page', 25)
        );

        return view('hr::reports.payrolls.deductions_penalties', $data);
    }

    /**
     * Display a dedicated page for a single employee's deductions & penalties details
     * with HR and Executive Director (CEO) opinions and approvals.
     */
    public function employeeDeductions(Request $request, int $employeeId)
    {
        $this->authorizePermission('hr.reports.payrolls.view');

        $filters = array_merge($request->all(), [
            'report_type'      => 'deductions_penalties',
            'employee_id'      => $employeeId,
            'violation_filter' => 'all',
        ]);

        $data = $this->reportService->getPrintData($filters);
        $record = $data['records']->first();

        if (!$record) {
            abort(404, __('Employee not found.'));
        }

        $resolvedDateRange = $data['resolvedDateRange'];
        $approval = DeductionApproval::with(['hrApprover', 'ceoApprover'])
            ->where('employee_id', $employeeId)
            ->where('month', $resolvedDateRange['month'])
            ->first();

        return view('hr::reports.payrolls.employee_deductions', [
            'record'            => $record,
            'resolvedDateRange' => $resolvedDateRange,
            'approval'          => $approval,
        ]);
    }

    /**
     * Save HR and Executive Director (CEO) opinions and approvals for an employee's deductions.
     */
    public function saveEmployeeDeductionApproval(Request $request, int $employeeId)
    {
        $this->authorizePermission('hr.reports.payrolls.view');

        $validated = $request->validate([
            'month'        => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'start_date'   => ['nullable', 'date'],
            'end_date'     => ['nullable', 'date'],
            'hr_opinion'   => ['nullable', 'string', 'max:2000'],
            'ceo_opinion'  => ['nullable', 'string', 'max:2000'],
            'action'       => ['nullable', 'string', 'in:save_opinions,approve_hr,unapprove_hr,approve_ceo,unapprove_ceo'],
        ]);

        $approval = DeductionApproval::firstOrNew([
            'employee_id' => $employeeId,
            'month'       => $validated['month'],
        ]);

        $approval->start_date  = $validated['start_date'] ?? $approval->start_date;
        $approval->end_date    = $validated['end_date'] ?? $approval->end_date;
        $approval->hr_opinion  = $validated['hr_opinion'] ?? $approval->hr_opinion;
        $approval->ceo_opinion = $validated['ceo_opinion'] ?? $approval->ceo_opinion;

        $action = $validated['action'] ?? 'save_opinions';
        if ($action === 'approve_hr') {
            $approval->hr_approved    = true;
            $approval->hr_approved_by = auth()->id();
            $approval->hr_approved_at = now();
        } elseif ($action === 'unapprove_hr') {
            $approval->hr_approved    = false;
            $approval->hr_approved_by = null;
            $approval->hr_approved_at = null;
        } elseif ($action === 'approve_ceo') {
            $approval->ceo_approved    = true;
            $approval->ceo_approved_by = auth()->id();
            $approval->ceo_approved_at = now();
        } elseif ($action === 'unapprove_ceo') {
            $approval->ceo_approved    = false;
            $approval->ceo_approved_by = null;
            $approval->ceo_approved_at = null;
        }

        $approval->save();

        return redirect()
            ->route('hr.reports.payrolls.deductions-penalties.show', [
                'employeeId' => $employeeId,
                'month'      => $validated['month'],
                'start_date' => $validated['start_date'] ?? null,
                'end_date'   => $validated['end_date'] ?? null,
            ])
            ->with('success', __('Opinions and approvals saved successfully.'));
    }

    /**
     * Render the printable version of the multi-row payroll sheet / loans / rewards / EOS.
     */
    public function print(Request $request)
    {
        $this->authorizePermission('hr.reports.payrolls.print');

        $data = $this->reportService->getPrintData(
            $request->all(),
            $request->filled('template_id') ? (int) $request->template_id : null
        );

        return view('hr::reports.payrolls.print', $data);
    }

    /**
     * Render a single employee payslip voucher document.
     */
    public function payslip(Request $request, int $itemId)
    {
        $this->authorizePermission('hr.reports.payrolls.view');

        $data = $this->reportService->getSinglePayslipData(
            $itemId,
            $request->filled('template_id') ? (int) $request->template_id : null
        );

        return view('hr::reports.payrolls.single_payslip', $data);
    }

    /**
     * Export payroll report to CSV / Excel spreadsheet.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizePermission('hr.reports.payrolls.export');

        return $this->reportService->exportCsv(
            $request->all(),
            $request->input('columns')
        );
    }

    /**
     * Helper to verify user permission or fallback gracefully.
     */
    protected function authorizePermission(string $permission): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }

        // If user has super_admin role, allow unconditionally
        if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
            return;
        }

        // Check exact permission or legacy payrolls view permission as fallback
        if (method_exists($user, 'can')) {
            if ($user->can($permission) || $user->can('hr.payrolls.view') || $user->can('hr.reports.view')) {
                return;
            }
        }

        abort(403, __('You do not have permission to access this report.'));
    }
}
