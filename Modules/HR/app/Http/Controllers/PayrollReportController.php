<?php

namespace Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\HR\Enums\EmployeeStatus;
use Modules\HR\Models\DeductionApproval;
use Modules\HR\Models\Department;
use Modules\HR\Models\Employee;
use Modules\HR\Models\ExitClearance;
use Modules\HR\Services\PayrollReportService;
use Modules\Nursery\Models\NurseryBranch;
use Modules\Settings\Models\PrintTemplate;
use Modules\Settings\Models\Setting;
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
     * Display the Resigned & Terminated Employees report.
     */
    public function resignedTerminated(Request $request)
    {
        $this->authorizePermission('hr.reports.payrolls.view');

        $data = $this->buildResignedTerminatedData($request);

        return view('hr::reports.payrolls.resigned_terminated', $data);
    }

    /**
     * Export Resigned & Terminated Employees report to CSV / Excel.
     */
    public function exportResignedTerminated(Request $request): StreamedResponse
    {
        $this->authorizePermission('hr.reports.payrolls.export');

        $data = $this->buildResignedTerminatedData($request);
        $records = $data['records'];
        $fileName = 'resigned_terminated_report_' . Carbon::now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        return response()->stream(function () use ($records) {
            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($output, [
                '#',
                __('Employee Code'),
                __('Employee Name'),
                __('Department'),
                __('Branch'),
                __('Status'),
                __('Hire Date'),
                __('Last Working Day'),
                __('Leaving Reason'),
                __('Clearance Status'),
                __('Net Settlement'),
            ]);

            foreach ($records as $index => $row) {
                fputcsv($output, [
                    $index + 1,
                    $row->employee_code,
                    $row->employee_name,
                    $row->department_name,
                    $row->branch_name,
                    $row->status_label,
                    $row->hire_date,
                    $row->exit_date,
                    $row->leaving_reason_label,
                    $row->clearance_status_label,
                    number_format($row->net_settlement, 2, '.', ''),
                ]);
            }

            fclose($output);
        }, 200, $headers);
    }

    /**
     * Print Resigned & Terminated Employees report.
     */
    public function printResignedTerminated(Request $request)
    {
        $this->authorizePermission('hr.reports.payrolls.print');

        $data = $this->buildResignedTerminatedData($request);
        $availableTemplates = $data['printTemplates'];
        $templateId = $request->filled('template_id') ? (int) $request->template_id : null;
        $template = $templateId
            ? $availableTemplates->where('id', $templateId)->first()
            : null;
        $template = $template
            ?? $availableTemplates->where('code', 'general_report')->first()
            ?? $availableTemplates->where('is_default', true)->first()
            ?? $availableTemplates->first();

        $globalSetting = Setting::first();

        return view('hr::reports.payrolls.resigned_terminated_print', array_merge($data, compact('template', 'availableTemplates', 'globalSetting')));
    }

    /**
     * Build filtered Resigned & Terminated Employees report data.
     */
    protected function buildResignedTerminatedData(Request $request): array
    {
        $monthInput = trim((string) $request->input('month', ''));
        $startInput = trim((string) $request->input('start_date', ''));
        $endInput   = trim((string) $request->input('end_date', ''));

        if ($startInput !== '' || $endInput !== '') {
            $startDate = $startInput !== '' ? Carbon::parse($startInput)->toDateString() : Carbon::parse($endInput)->startOfMonth()->toDateString();
            $endDate   = $endInput !== '' ? Carbon::parse($endInput)->toDateString() : Carbon::parse($startInput)->endOfMonth()->toDateString();
            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }
            $month = $monthInput !== '' ? $monthInput : Carbon::parse($startDate)->format('Y-m');
        } elseif ($monthInput !== '' && preg_match('/^\d{4}-\d{2}$/', $monthInput)) {
            $m = Carbon::createFromFormat('Y-m', $monthInput);
            $startDate = $m->copy()->startOfMonth()->toDateString();
            $endDate   = $m->copy()->endOfMonth()->toDateString();
            $month     = $m->format('Y-m');
        } else {
            $now       = Carbon::now();
            $month     = $now->format('Y-m');
            $startDate = $now->copy()->startOfMonth()->toDateString();
            $endDate   = $now->copy()->endOfMonth()->toDateString();
        }

        $statusFilter = $request->input('status', 'all');
        $targetStatuses = match ($statusFilter) {
            'resigned'   => [EmployeeStatus::RESIGNED->value],
            'terminated' => [EmployeeStatus::TERMINATED->value],
            default      => [EmployeeStatus::RESIGNED->value, EmployeeStatus::TERMINATED->value],
        };

        $empQuery = Employee::with([
            'translations',
            'department.translations',
            'primaryBranch.translations',
            'jobTitle.translations',
        ])->whereIn('status', $targetStatuses);

        if ($request->filled('department_id')) {
            $empQuery->where('department_id', $request->input('department_id'));
        }
        if ($request->filled('branch_id')) {
            $empQuery->where('primary_branch_id', $request->input('branch_id'));
        }

        $employees = $empQuery->orderBy('updated_at', 'desc')->get();
        $clearancesByEmp = ExitClearance::whereIn('employee_id', $employees->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->groupBy('employee_id');

        $records = $employees->map(function (Employee $emp) use ($clearancesByEmp) {
            $clearance = $clearancesByEmp->get($emp->id)?->first();
            $exitDate = $clearance?->last_working_day?->format('Y-m-d')
                ?? $clearance?->resignation_date?->format('Y-m-d')
                ?? $emp->updated_at?->format('Y-m-d');

            return (object) [
                'employee_id'            => $emp->id,
                'employee_code'          => $emp->employee_code ?? '-',
                'employee_name'          => $emp->name ?? '-',
                'job_title'              => $emp->jobTitle?->name ?? '-',
                'department_name'        => $emp->department?->name ?? '-',
                'branch_name'            => $emp->primaryBranch?->name ?? '-',
                'status_value'           => $emp->status?->value ?? '-',
                'status_label'           => $emp->status?->label() ?? '-',
                'status_badge'           => $emp->status?->badgeColor() ?? 'bg-label-secondary',
                'hire_date'              => $emp->hire_date ? $emp->hire_date->format('Y-m-d') : '-',
                'exit_date'              => $exitDate ?: '-',
                'leaving_reason_label'   => $clearance?->leaving_reason ? __(ucfirst($clearance->leaving_reason)) : ($emp->status?->label() ?? '-'),
                'reason_details'         => $clearance?->reason_details ?? '-',
                'clearance_id'           => $clearance?->id,
                'clearance_code'         => $clearance?->clearance_code,
                'clearance_status_label' => $clearance?->status?->label() ?? __('No Clearance'),
                'clearance_status_badge' => $clearance?->status?->badgeClass() ?? 'bg-label-secondary',
                'net_settlement'         => (float) ($clearance?->net_settlement_amount ?? 0),
            ];
        })->filter(function ($row) use ($startDate, $endDate) {
            if ($row->exit_date === '-') {
                return false;
            }
            return $row->exit_date >= $startDate && $row->exit_date <= $endDate;
        })->values();

        $kpis = [
            'total_exits'          => $records->count(),
            'resigned_count'       => $records->where('status_value', EmployeeStatus::RESIGNED->value)->count(),
            'terminated_count'     => $records->where('status_value', EmployeeStatus::TERMINATED->value)->count(),
            'total_net_settlement' => (float) $records->sum('net_settlement'),
        ];

        $departments    = Department::with('translations')->get();
        $branches       = NurseryBranch::with('translations')->get();
        $printTemplates = PrintTemplate::where('is_active', true)->get();
        $resolvedDateRange = [
            'month'      => $month,
            'start_date' => $startDate,
            'end_date'   => $endDate,
        ];

        return compact('records', 'kpis', 'departments', 'branches', 'printTemplates', 'resolvedDateRange');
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
