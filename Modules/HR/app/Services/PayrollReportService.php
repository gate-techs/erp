<?php

namespace Modules\HR\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\AuditLog\Models\ActivityLog;
use Modules\HR\Enums\LoanStatus;
use Modules\HR\Enums\LoanType;
use Modules\HR\Enums\PayrollPaymentStatus;
use Modules\HR\Enums\PayrollStatus;
use Modules\HR\Enums\PenaltyStatus;
use Modules\HR\Enums\RewardStatus;
use Modules\HR\Models\Department;
use Modules\HR\Models\Employee;
use Modules\HR\Models\Payroll;
use Modules\HR\Models\PayrollItem;
use Modules\HR\Repositories\Contracts\PayrollReportRepositoryInterface;
use Modules\Nursery\Models\NurseryBranch;
use Modules\Settings\Models\PrintTemplate;
use Modules\Settings\Models\Setting;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollReportService
{
    public function __construct(
        protected PayrollReportRepositoryInterface $reportRepository
    ) {}

    /**
     * Get all available report columns based on report type.
     *
     * @param string $reportType
     * @return array<string, array<string, mixed>>
     */
    public function getAvailableColumns(string $reportType = 'payroll_sheet'): array
    {
        if ($reportType === 'loans') {
            return [
                'index' => [
                    'label'   => '#',
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '45px',
                ],
                'code' => [
                    'label'   => __('Employee Code'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '90px',
                ],
                'employee' => [
                    'label'   => __('Employee Name'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'department' => [
                    'label'   => __('Department'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'branch' => [
                    'label'   => __('Branch'),
                    'default' => false,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'loan_type' => [
                    'label'   => __('Loan Type'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '100px',
                ],
                'start_date' => [
                    'label'   => __('Start Date'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '95px',
                ],
                'amount' => [
                    'label'   => __('Total Loan Amount'),
                    'default' => true,
                    'class'   => 'text-center fw-bold',
                    'width'   => '100px',
                ],
                'installments_count' => [
                    'label'   => __('Installments'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '80px',
                ],
                'monthly_installment' => [
                    'label'   => __('Monthly Installment'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '100px',
                ],
                'total_paid' => [
                    'label'   => __('Total Paid'),
                    'default' => true,
                    'class'   => 'text-center text-success',
                    'width'   => '100px',
                ],
                'remaining_amount' => [
                    'label'   => __('Remaining Amount'),
                    'default' => true,
                    'class'   => 'text-center fw-bold text-danger',
                    'width'   => '100px',
                ],
                'status' => [
                    'label'   => __('Status'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '90px',
                ],
            ];
        }

        if ($reportType === 'rewards_penalties') {
            return [
                'index' => [
                    'label'   => '#',
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '45px',
                ],
                'code' => [
                    'label'   => __('Employee Code'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '90px',
                ],
                'employee' => [
                    'label'   => __('Employee Name'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'department' => [
                    'label'   => __('Department'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'branch' => [
                    'label'   => __('Branch'),
                    'default' => false,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'item_kind' => [
                    'label'   => __('Item Type'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '110px',
                ],
                'date' => [
                    'label'   => __('Date'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '95px',
                ],
                'amount' => [
                    'label'   => __('Amount'),
                    'default' => true,
                    'class'   => 'text-center fw-bold',
                    'width'   => '95px',
                ],
                'type_name' => [
                    'label'   => __('Classification'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'reason' => [
                    'label'   => __('Reason'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'status' => [
                    'label'   => __('Status'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '90px',
                ],
                'approved_by' => [
                    'label'   => __('Approved By'),
                    'default' => false,
                    'class'   => '',
                    'width'   => 'auto',
                ],
            ];
        }

        if ($reportType === 'deductions_penalties') {
            return [
                'index' => [
                    'label'   => '#',
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '45px',
                ],
                'code' => [
                    'label'   => __('Employee Code'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '95px',
                ],
                'employee' => [
                    'label'   => __('Employee Name'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '180px',
                ],
                'department' => [
                    'label'   => __('Department'),
                    'default' => false,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'branch' => [
                    'label'   => __('Branch'),
                    'default' => false,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'absence' => [
                    'label'   => __('Absence'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '210px',
                ],
                'lateness' => [
                    'label'   => __('Lateness'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '230px',
                ],
                'missing_punch' => [
                    'label'   => __('Missing Fingerprint'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '210px',
                ],
                'early_leave' => [
                    'label'   => __('Early Leave'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '200px',
                ],
                'loan_installments' => [
                    'label'   => __('Loan Installments'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '200px',
                ],
                'penalties' => [
                    'label'   => __('Penalties'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '270px',
                ],
                'total_penalty_amount' => [
                    'label'   => __('Total Penalties'),
                    'default' => true,
                    'class'   => 'text-center fw-bold text-danger',
                    'width'   => '110px',
                ],
                'actions' => [
                    'label'   => __('Details'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '85px',
                ],
            ];
        }

        if ($reportType === 'eos') {
            return [
                'index' => [
                    'label'   => '#',
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '45px',
                ],
                'code' => [
                    'label'   => __('Employee Code'),
                    'default' => true,
                    'class'   => '',
                    'width'   => '90px',
                ],
                'employee' => [
                    'label'   => __('Employee Name'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'department' => [
                    'label'   => __('Department'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'branch' => [
                    'label'   => __('Branch'),
                    'default' => true,
                    'class'   => '',
                    'width'   => 'auto',
                ],
                'hire_date' => [
                    'label'   => __('Hire Date'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '95px',
                ],
                'service_duration' => [
                    'label'   => __('Service Period'),
                    'default' => true,
                    'class'   => 'text-center font-monospace',
                    'width'   => '130px',
                ],
                'monthly_salary' => [
                    'label'   => __('Monthly Basic Wage'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '110px',
                ],
                'tier1_provision' => [
                    'label'   => __('Tier 1 (<= 5 Yrs)'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '110px',
                ],
                'tier2_provision' => [
                    'label'   => __('Tier 2 (> 5 Yrs)'),
                    'default' => true,
                    'class'   => 'text-center',
                    'width'   => '110px',
                ],
                'total_eos_provision' => [
                    'label'   => __('Total Cumulative EOS'),
                    'default' => true,
                    'class'   => 'text-center fw-bold text-primary fs-6',
                    'width'   => '130px',
                ],
            ];
        }

        // Default: 'payroll_sheet' (Monthly Payroll Sheet)
        return [
            'index' => [
                'label'   => '#',
                'default' => true,
                'class'   => 'text-center',
                'width'   => '45px',
            ],
            'code' => [
                'label'   => __('Employee Code'),
                'default' => true,
                'class'   => '',
                'width'   => '90px',
            ],
            'employee' => [
                'label'   => __('Employee Name'),
                'default' => true,
                'class'   => '',
                'width'   => 'auto',
            ],
            'changes' => [
                'label'   => __('Changes'),
                'default' => true,
                'class'   => 'text-center',
                'width'   => '120px',
            ],
            'job_title' => [
                'label'   => __('Job Description'),
                'default' => true,
                'class'   => '',
                'width'   => 'auto',
            ],
            'department' => [
                'label'   => __('Department'),
                'default' => true,
                'class'   => '',
                'width'   => 'auto',
            ],
            'branch' => [
                'label'   => __('Branch'),
                'default' => true,
                'class'   => '',
                'width'   => 'auto',
            ],
            'iban' => [
                'label'   => __('IBAN'),
                'default' => true,
                'class'   => 'text-center font-monospace',
                'width'   => '180px',
            ],
            'hire_date' => [
                'label'   => __('Hire Date'),
                'default' => true,
                'class'   => 'text-center font-monospace',
                'width'   => '110px',
            ],
            'basic_salary' => [
                'label'   => __('Basic Salary'),
                'default' => true,
                'class'   => 'text-center',
                'width'   => '95px',
            ],
            'allowances' => [
                'label'   => __('Allowances'),
                'default' => true,
                'class'   => 'text-center',
                'width'   => '90px',
            ],
            'overtime' => [
                'label'   => __('Overtime'),
                'default' => true,
                'class'   => 'text-center',
                'width'   => '85px',
            ],
            'rewards' => [
                'label'   => __('Rewards'),
                'default' => true,
                'class'   => 'text-center',
                'width'   => '85px',
            ],
            'gross_salary' => [
                'label'   => __('Total Gross'),
                'default' => true,
                'class'   => 'text-center fw-bold text-dark',
                'width'   => '100px',
            ],
            'late_deduction' => [
                'label'   => __('Late Deduct'),
                'default' => false,
                'class'   => 'text-center',
                'width'   => '85px',
            ],
            'absence_deduction' => [
                'label'   => __('Absence Deduct'),
                'default' => false,
                'class'   => 'text-center',
                'width'   => '85px',
            ],
            'loans_deduction' => [
                'label'   => __('Loans Deduct'),
                'default' => true,
                'class'   => 'text-center text-danger',
                'width'   => '90px',
            ],
            'penalties_deduction' => [
                'label'   => __('Penalties'),
                'default' => false,
                'class'   => 'text-center text-danger',
                'width'   => '85px',
            ],
            'insurance_deduction' => [
                'label'   => __('Insurance'),
                'default' => false,
                'class'   => 'text-center',
                'width'   => '85px',
            ],
            'total_deductions' => [
                'label'   => __('Total Deductions'),
                'default' => true,
                'class'   => 'text-center fw-bold text-danger',
                'width'   => '100px',
            ],
            'net_salary' => [
                'label'   => __('Net Salary'),
                'default' => true,
                'class'   => 'text-center fw-bold text-success fs-6',
                'width'   => '110px',
            ],
            'payment_status' => [
                'label'   => __('Payment Status'),
                'default' => true,
                'class'   => 'text-center',
                'width'   => '95px',
            ],
            'actions' => [
                'label'   => __('Payslip'),
                'default' => true,
                'class'   => 'text-center',
                'width'   => '75px',
            ],
        ];
    }

    /**
     * Resolve boolean status for each column based on request or defaults.
     *
     * @param string $reportType
     * @param array<string>|null $requestedColumns
     * @return array<string, bool>
     */
    public function resolveSelectedColumns(string $reportType = 'payroll_sheet', ?array $requestedColumns = null): array
    {
        $all = $this->getAvailableColumns($reportType);
        $selected = [];

        if (is_array($requestedColumns)) {
            foreach ($all as $key => $col) {
                $selected[$key] = in_array($key, $requestedColumns);
            }
        } else {
            foreach ($all as $key => $col) {
                $selected[$key] = (bool) $col['default'];
            }
        }

        return $selected;
    }

    /**
     * Determine whether the current payroll_sheet report filters target Head Office only.
     */
    protected function isHeadOfficePayrollReport(array $filters): bool
    {
        if (($filters['branch_id'] ?? null) === 'head_office') {
            return true;
        }

        if (!empty($filters['payroll_id'])) {
            return (bool) Payroll::where('id', $filters['payroll_id'])->value('is_head_office');
        }

        return false;
    }

    /**
     * Strip overtime and punch-in/out attendance deduction columns for Head Office payroll reports.
     */
    protected function applyHeadOfficeColumnRules(string $reportType, array $filters, array &$availableColumns, array &$selectedColumns): void
    {
        if ($reportType !== 'payroll_sheet' || !$this->isHeadOfficePayrollReport($filters)) {
            return;
        }

        foreach (['overtime', 'late_deduction', 'absence_deduction'] as $col) {
            unset($availableColumns[$col]);
            $selectedColumns[$col] = false;
        }
    }

    /**
     * Get complete data needed for the interactive report index page.
     *
     * @param array<string, mixed> $filters
     * @param int $perPage
     * @return array<string, mixed>
     */
    public function getReportData(array $filters = [], int $perPage = 25): array
    {
        $reportType = $filters['report_type'] ?? 'payroll_sheet';
        if ($reportType === 'payroll_sheet' && empty($filters['payroll_id']) && empty($filters['payroll_month'])) {
            $latestId = Payroll::where('status', '!=', PayrollStatus::CANCELLED->value)
                ->orderBy('payroll_month', 'desc')
                ->orderBy('id', 'desc')
                ->value('id');
            if ($latestId) {
                $filters['payroll_id'] = $latestId;
            }
        }
        $availableColumns = $this->getAvailableColumns($reportType);
        $selectedColumns  = $this->resolveSelectedColumns($reportType, $filters['columns'] ?? null);
        $this->applyHeadOfficeColumnRules($reportType, $filters, $availableColumns, $selectedColumns);

        $kpis = [];

        if ($reportType === 'loans') {
            $records = $this->reportRepository->getLoansPaginated($filters, $perPage);
            $kpis    = $this->reportRepository->getLoansKPIs($filters);
        } elseif ($reportType === 'rewards_penalties') {
            $records = $this->reportRepository->getRewardsPenaltiesPaginated($filters, $perPage);
            $kpis    = $this->reportRepository->getRewardsPenaltiesKPIs($filters);
        } elseif ($reportType === 'deductions_penalties') {
            $records = $this->reportRepository->getDeductionsPenaltiesPaginated($filters, $perPage);
            $kpis    = $this->reportRepository->getDeductionsPenaltiesKPIs($filters);
        } elseif ($reportType === 'eos') {
            $records = $this->reportRepository->getEosProvisionsPaginated($filters, $perPage);
            $kpis    = $this->reportRepository->getEosProvisionsKPIs($filters);
        } else {
            // Default: 'payroll_sheet'
            $records = $this->reportRepository->getPayrollSheetPaginated($filters, $perPage);
            $this->attachChangeIndicators($records->getCollection());
            $kpis    = $this->reportRepository->getPayrollSheetKPIs($filters);
        }

        $resolvedDateRange = $this->reportRepository->resolveDeductionsDateRange($filters);

        $departments = Department::all();
        $branches    = NurseryBranch::all();
        $employees   = Employee::select('id', 'employee_code')->with('translations')->orderBy('id', 'desc')->get();
        $payrolls    = Payroll::where('status', '!=', PayrollStatus::CANCELLED->value)
            ->orderBy('payroll_month', 'desc')
            ->orderBy('id', 'desc')
            ->get();
        $loanStatuses = LoanStatus::cases();
        $loanTypes    = LoanType::cases();
        $paymentStatuses = PayrollPaymentStatus::cases();
        $penaltyStatuses = PenaltyStatus::cases();

        $printTemplates = PrintTemplate::where('is_active', true)->get();
        $defaultTemplate = $printTemplates->where('code', 'payslip_voucher')->first()
            ?? $printTemplates->where('is_default', true)->first()
            ?? $printTemplates->first();

        return compact(
            'reportType',
            'records',
            'kpis',
            'availableColumns',
            'selectedColumns',
            'departments',
            'branches',
            'employees',
            'payrolls',
            'loanStatuses',
            'loanTypes',
            'paymentStatuses',
            'penaltyStatuses',
            'resolvedDateRange',
            'printTemplates',
            'defaultTemplate'
        );
    }

    /**
     * Get complete data needed for the print document.
     *
     * @param array<string, mixed> $filters
     * @param int|null $templateId
     * @return array<string, mixed>
     */
    public function getPrintData(array $filters = [], ?int $templateId = null): array
    {
        $reportType = $filters['report_type'] ?? 'payroll_sheet';
        if ($reportType === 'payroll_sheet' && empty($filters['payroll_id']) && empty($filters['payroll_month'])) {
            $latestId = Payroll::where('status', '!=', PayrollStatus::CANCELLED->value)
                ->orderBy('payroll_month', 'desc')
                ->orderBy('id', 'desc')
                ->value('id');
            if ($latestId) {
                $filters['payroll_id'] = $latestId;
            }
        }
        $availableColumns = $this->getAvailableColumns($reportType);
        $selectedColumns  = $this->resolveSelectedColumns($reportType, $filters['columns'] ?? null);
        $this->applyHeadOfficeColumnRules($reportType, $filters, $availableColumns, $selectedColumns);

        $kpis = [];

        if ($reportType === 'loans') {
            $records = $this->reportRepository->getLoansRecords($filters);
            $kpis    = $this->reportRepository->getLoansKPIs($filters);
        } elseif ($reportType === 'rewards_penalties') {
            $records = $this->reportRepository->getRewardsPenaltiesRecords($filters);
            $kpis    = $this->reportRepository->getRewardsPenaltiesKPIs($filters);
        } elseif ($reportType === 'deductions_penalties') {
            $records = $this->reportRepository->getDeductionsPenaltiesRecords($filters);
            $kpis    = $this->reportRepository->getDeductionsPenaltiesKPIs($filters);
        } elseif ($reportType === 'eos') {
            $records = $this->reportRepository->getEosProvisionsRecords($filters);
            $kpis    = $this->reportRepository->getEosProvisionsKPIs($filters);
        } else {
            $records = $this->reportRepository->getPayrollSheetRecords($filters);
            $this->attachChangeIndicators($records);
            $kpis    = $this->reportRepository->getPayrollSheetKPIs($filters);
        }

        $resolvedDateRange = $this->reportRepository->resolveDeductionsDateRange($filters);

        $availableTemplates = PrintTemplate::where('is_active', true)->get();
        $template = null;

        if ($templateId) {
            $template = $availableTemplates->where('id', $templateId)->first();
        }

        $template = $template
            ?? $availableTemplates->where('code', 'payslip_voucher')->first()
            ?? $availableTemplates->where('code', 'general_report')->first()
            ?? $availableTemplates->where('is_default', true)->first()
            ?? $availableTemplates->first();

        $globalSetting = Setting::first();

        return compact(
            'reportType',
            'records',
            'kpis',
            'availableColumns',
            'selectedColumns',
            'resolvedDateRange',
            'template',
            'availableTemplates',
            'globalSetting'
        );
    }

    /**
     * Get data for a single employee payslip voucher print.
     *
     * @param int $itemId
     * @param int|null $templateId
     * @return array<string, mixed>
     */
    public function getSinglePayslipData(int $itemId, ?int $templateId = null): array
    {
        $item = $this->reportRepository->findPayrollItemWithDetails($itemId);
        if (!$item) {
            abort(404, __('Payroll item not found.'));
        }

        $availableTemplates = PrintTemplate::where('is_active', true)->get();
        $template = null;

        if ($templateId) {
            $template = $availableTemplates->where('id', $templateId)->first();
        }

        $template = $template
            ?? $availableTemplates->where('code', 'payslip_voucher')->first()
            ?? $availableTemplates->where('code', 'general_report')->first()
            ?? $availableTemplates->first();

        $globalSetting = Setting::first();

        return compact('item', 'template', 'availableTemplates', 'globalSetting');
    }

    /**
     * Stream CSV export for the filtered records.
     *
     * @param array<string, mixed> $filters
     * @param array<string>|null $requestedColumns
     * @return StreamedResponse
     */
    public function exportCsv(array $filters = [], ?array $requestedColumns = null): StreamedResponse
    {
        $reportType = $filters['report_type'] ?? 'payroll_sheet';
        if ($reportType === 'payroll_sheet' && empty($filters['payroll_id']) && empty($filters['payroll_month'])) {
            $latestId = Payroll::where('status', '!=', PayrollStatus::CANCELLED->value)
                ->orderBy('payroll_month', 'desc')
                ->orderBy('id', 'desc')
                ->value('id');
            if ($latestId) {
                $filters['payroll_id'] = $latestId;
            }
        }
        $availableColumns = $this->getAvailableColumns($reportType);
        $selectedColumns  = $this->resolveSelectedColumns($reportType, $requestedColumns);
        $this->applyHeadOfficeColumnRules($reportType, $filters, $availableColumns, $selectedColumns);

        $fileName = "payroll_{$reportType}_report_" . Carbon::now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        return response()->stream(function () use ($filters, $reportType, $availableColumns, $selectedColumns) {
            $output = fopen('php://output', 'w');
            // UTF-8 BOM for Arabic in Excel
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Write Header
            $headerRow = [];
            foreach ($availableColumns as $colKey => $colDef) {
                if ($colKey === 'actions') continue;
                if (!empty($selectedColumns[$colKey])) {
                    $headerRow[] = $colDef['label'];
                }
            }
            fputcsv($output, $headerRow);

            if ($reportType === 'loans') {
                $records = $this->reportRepository->getLoansRecords($filters);
                foreach ($records as $index => $row) {
                    $dataRow = [];
                    if (!empty($selectedColumns['index'])) $dataRow[] = $index + 1;
                    if (!empty($selectedColumns['code'])) $dataRow[] = $row->employee->employee_code ?? '-';
                    if (!empty($selectedColumns['employee'])) $dataRow[] = $row->employee->name ?? '-';
                    if (!empty($selectedColumns['job_title'])) $dataRow[] = $row->employee->jobTitle->name ?? '-';
                    if (!empty($selectedColumns['department'])) $dataRow[] = $row->employee->department->name ?? '-';
                    if (!empty($selectedColumns['branch'])) $dataRow[] = $row->employee?->is_head_office ? __('Head Office') : ($row->employee->primaryBranch->name ?? '-');
                    if (!empty($selectedColumns['iban'])) $dataRow[] = $row->iban ?: ($row->employee->iban ?? '-');
                    if (!empty($selectedColumns['loan_type'])) $dataRow[] = $row->type?->label() ?? '-';
                    if (!empty($selectedColumns['start_date'])) $dataRow[] = $row->start_date ? Carbon::parse($row->start_date)->format('Y-m-d') : '-';
                    if (!empty($selectedColumns['amount'])) $dataRow[] = $row->amount;
                    if (!empty($selectedColumns['installments_count'])) $dataRow[] = $row->installments_count;
                    if (!empty($selectedColumns['monthly_installment'])) $dataRow[] = $row->monthly_installment;
                    if (!empty($selectedColumns['total_paid'])) $dataRow[] = $row->total_paid;
                    if (!empty($selectedColumns['remaining_amount'])) $dataRow[] = $row->remaining_amount;
                    if (!empty($selectedColumns['status'])) $dataRow[] = $row->status?->label() ?? '-';

                    fputcsv($output, $dataRow);
                }
            } elseif ($reportType === 'rewards_penalties') {
                $records = $this->reportRepository->getRewardsPenaltiesRecords($filters);
                foreach ($records as $index => $row) {
                    $dataRow = [];
                    if (!empty($selectedColumns['index'])) $dataRow[] = $index + 1;
                    if (!empty($selectedColumns['code'])) $dataRow[] = $row->employee->employee_code ?? '-';
                    if (!empty($selectedColumns['employee'])) $dataRow[] = $row->employee->name ?? '-';
                    if (!empty($selectedColumns['job_title'])) $dataRow[] = $row->employee->jobTitle->name ?? '-';
                    if (!empty($selectedColumns['department'])) $dataRow[] = $row->employee->department->name ?? '-';
                    if (!empty($selectedColumns['branch'])) $dataRow[] = $row->employee?->is_head_office ? __('Head Office') : ($row->employee->primaryBranch->name ?? '-');
                    if (!empty($selectedColumns['iban'])) $dataRow[] = $row->iban ?: ($row->employee->iban ?? '-');
                    if (!empty($selectedColumns['item_kind'])) $dataRow[] = $row->item_kind_label;
                    if (!empty($selectedColumns['date'])) $dataRow[] = $row->date ? Carbon::parse($row->date)->format('Y-m-d') : '-';
                    if (!empty($selectedColumns['amount'])) $dataRow[] = ($row->item_kind === 'penalty' ? '-' : '+') . $row->amount;
                    if (!empty($selectedColumns['type_name'])) $dataRow[] = $row->type_name;
                    if (!empty($selectedColumns['reason'])) $dataRow[] = $row->reason ?? '-';
                    if (!empty($selectedColumns['status'])) $dataRow[] = $row->status?->label() ?? '-';
                    if (!empty($selectedColumns['approved_by'])) $dataRow[] = $row->approved_by;

                    fputcsv($output, $dataRow);
                }
            } elseif ($reportType === 'deductions_penalties') {
                $records = $this->reportRepository->getDeductionsPenaltiesRecords($filters);
                foreach ($records as $index => $row) {
                    $dataRow = [];
                    if (!empty($selectedColumns['index'])) $dataRow[] = $index + 1;
                    if (!empty($selectedColumns['code'])) $dataRow[] = $row->employee_code;
                    if (!empty($selectedColumns['employee'])) $dataRow[] = $row->employee_name;
                    if (!empty($selectedColumns['department'])) $dataRow[] = $row->employee->department->name ?? '-';
                    if (!empty($selectedColumns['branch'])) $dataRow[] = $row->employee?->is_head_office ? __('Head Office') : ($row->employee->primaryBranch->name ?? '-');
                    if (!empty($selectedColumns['iban'])) $dataRow[] = $row->iban ?: ($row->employee->iban ?? '-');
                    if (!empty($selectedColumns['absence'])) {
                        if ($row->absence_count > 0) {
                            $dates = $row->absence_days->map(fn($d) => "{$d->date} ({$d->day_name})")->implode(' | ');
                            $dataRow[] = "{$row->absence_count} يوم: {$dates}";
                        } else {
                            $dataRow[] = '0';
                        }
                    }
                    if (!empty($selectedColumns['lateness'])) {
                        if ($row->late_count > 0) {
                            $dates = $row->late_details->map(fn($d) => "{$d->date} ({$d->day_name} - {$d->late_minutes} د)")->implode(' | ');
                            $dataRow[] = "{$row->late_count} مرة ({$row->total_late_minutes} د): {$dates}";
                        } else {
                            $dataRow[] = '0';
                        }
                    }
                    if (!empty($selectedColumns['missing_punch'])) {
                        if ($row->missing_punch_count > 0) {
                            $dates = $row->missing_punch_details->map(fn($d) => "{$d->date} ({$d->day_name} - {$d->missing_label})")->implode(' | ');
                            $dataRow[] = "{$row->missing_punch_count} مرة: {$dates}";
                        } else {
                            $dataRow[] = '0';
                        }
                    }
                    if (!empty($selectedColumns['early_leave'])) {
                        if ($row->early_leave_count > 0) {
                            $dates = $row->early_leave_details->map(fn($d) => "{$d->date} ({$d->day_name} - {$d->early_leave_minutes} د [{$d->check_out}])")->implode(' | ');
                            $dataRow[] = "{$row->early_leave_count} مرة ({$row->total_early_leave_minutes} د): {$dates}";
                        } else {
                            $dataRow[] = '0';
                        }
                    }
                    if (!empty($selectedColumns['loan_installments'])) {
                        if ($row->loan_installments_count > 0) {
                            $dates = $row->loan_installments_details->map(fn($d) => "{$d->due_date} ({$d->day_name}) - " . number_format($d->amount, 2))->implode(' | ');
                            $dataRow[] = "{$row->loan_installments_count} قسط (" . number_format($row->loan_installments_total_amount, 2) . "): {$dates}";
                        } else {
                            $dataRow[] = '0';
                        }
                    }
                    if (!empty($selectedColumns['penalties'])) {
                        if ($row->penalties_count > 0) {
                            $list = $row->penalties_details->map(fn($p) => "{$p->date} ({$p->day_name}) - {$p->type_name} [{$p->calculation_summary}] (" . number_format($p->amount, 2) . ") - {$p->reason}")->implode(' | ');
                            $dataRow[] = "{$row->penalties_count} جزاء: {$list}";
                        } else {
                            $dataRow[] = '0';
                        }
                    }
                    if (!empty($selectedColumns['total_penalty_amount'])) {
                        $dataRow[] = number_format($row->penalties_total_amount, 2, '.', '');
                    }

                    fputcsv($output, $dataRow);
                }
            } elseif ($reportType === 'eos') {
                $records = $this->reportRepository->getEosProvisionsRecords($filters);
                foreach ($records as $index => $row) {
                    $dataRow = [];
                    if (!empty($selectedColumns['index'])) $dataRow[] = $index + 1;
                    if (!empty($selectedColumns['code'])) $dataRow[] = $row->employee->employee_code ?? '-';
                    if (!empty($selectedColumns['employee'])) $dataRow[] = $row->employee->name ?? '-';
                    if (!empty($selectedColumns['job_title'])) $dataRow[] = $row->employee->jobTitle->name ?? '-';
                    if (!empty($selectedColumns['department'])) $dataRow[] = $row->employee->department->name ?? '-';
                    if (!empty($selectedColumns['branch'])) $dataRow[] = $row->employee?->is_head_office ? __('Head Office') : ($row->employee->primaryBranch->name ?? '-');
                    if (!empty($selectedColumns['iban'])) $dataRow[] = $row->iban ?: ($row->employee->iban ?? '-');
                    if (!empty($selectedColumns['hire_date'])) $dataRow[] = $row->hire_date;
                    if (!empty($selectedColumns['service_duration'])) $dataRow[] = $row->service_duration_text;
                    if (!empty($selectedColumns['monthly_salary'])) $dataRow[] = $row->monthly_salary;
                    if (!empty($selectedColumns['tier1_provision'])) $dataRow[] = $row->tier1_provision;
                    if (!empty($selectedColumns['tier2_provision'])) $dataRow[] = $row->tier2_provision;
                    if (!empty($selectedColumns['total_eos_provision'])) $dataRow[] = $row->total_eos_provision;

                    fputcsv($output, $dataRow);
                }
            } else {
                // Payroll Sheet
                $records = $this->reportRepository->getPayrollSheetRecords($filters);
                $this->attachChangeIndicators($records);
                foreach ($records as $index => $row) {
                    $dataRow = [];
                    if (!empty($selectedColumns['index'])) $dataRow[] = $index + 1;
                    if (!empty($selectedColumns['code'])) $dataRow[] = $row->employee->employee_code ?? '-';
                    if (!empty($selectedColumns['employee'])) $dataRow[] = $row->employee->name ?? '-';
                    if (!empty($selectedColumns['changes'])) $dataRow[] = $row->change_codes ?: '-';
                    if (!empty($selectedColumns['job_title'])) $dataRow[] = $row->employee->jobTitle->name ?? '-';
                    if (!empty($selectedColumns['department'])) $dataRow[] = $row->employee->department->name ?? '-';
                    if (!empty($selectedColumns['branch'])) $dataRow[] = $row->employee?->is_head_office ? __('Head Office') : ($row->employee->primaryBranch->name ?? '-');
                    if (!empty($selectedColumns['iban'])) $dataRow[] = $row->iban ?: ($row->employee->iban ?? '-');
                    if (!empty($selectedColumns['hire_date'])) $dataRow[] = $row->employee?->hire_date ? Carbon::parse($row->employee->hire_date)->format('Y-m-d') : '-';
                    if (!empty($selectedColumns['basic_salary'])) $dataRow[] = $row->basic_salary;
                    if (!empty($selectedColumns['allowances'])) $dataRow[] = $row->allowances_amount;
                    if (!empty($selectedColumns['overtime'])) $dataRow[] = $row->overtime_amount;
                    if (!empty($selectedColumns['rewards'])) $dataRow[] = $row->rewards_amount;
                    if (!empty($selectedColumns['gross_salary'])) $dataRow[] = $row->gross_salary;
                    if (!empty($selectedColumns['late_deduction'])) $dataRow[] = $row->late_deduction;
                    if (!empty($selectedColumns['absence_deduction'])) $dataRow[] = $row->absence_deduction;
                    if (!empty($selectedColumns['loans_deduction'])) $dataRow[] = $row->loans_deduction;
                    if (!empty($selectedColumns['penalties_deduction'])) $dataRow[] = $row->penalties_deduction;
                    if (!empty($selectedColumns['insurance_deduction'])) $dataRow[] = $row->insurance_deduction;
                    if (!empty($selectedColumns['total_deductions'])) $dataRow[] = $row->total_deductions;
                    if (!empty($selectedColumns['net_salary'])) $dataRow[] = $row->net_salary;
                    if (!empty($selectedColumns['payment_status'])) $dataRow[] = $row->payment_status?->label() ?? '-';

                    fputcsv($output, $dataRow);
                }
            }

            fclose($output);
        }, 200, $headers);
    }

    /**
     * Attach change indicators (NEW, SAL, IBAN, JOB) to payroll sheet items
     * by comparing with the previous month's payroll snapshot and Employee audit logs.
     */
    protected function attachChangeIndicators(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        $employeeIds = $items->pluck('employee_id')->filter()->unique()->values()->all();
        $months = $items->map(fn ($item) => $item->payroll?->payroll_month)->filter()->unique()->values();

        // Map previous month payroll items: [$month][$employee_id] => PayrollItem
        $prevMonthItems = [];
        $hasPrevMonthPayroll = [];
        $auditChangesByMonth = [];

        foreach ($months as $month) {
            if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
                continue;
            }
            $monthCarbon = Carbon::createFromFormat('Y-m', $month);
            $prevMonth = $monthCarbon->copy()->subMonth()->format('Y-m');

            $prevPayrollIds = Payroll::where('payroll_month', $prevMonth)
                ->where('status', '!=', PayrollStatus::CANCELLED->value)
                ->pluck('id');

            $hasPrevMonthPayroll[$month] = $prevPayrollIds->isNotEmpty();

            if ($prevPayrollIds->isNotEmpty() && !empty($employeeIds)) {
                $prevItems = PayrollItem::whereIn('payroll_id', $prevPayrollIds)
                    ->whereIn('employee_id', $employeeIds)
                    ->orderBy('id', 'desc')
                    ->get();

                foreach ($prevItems as $pi) {
                    if (!isset($prevMonthItems[$month][$pi->employee_id])) {
                        $prevMonthItems[$month][$pi->employee_id] = $pi;
                    }
                }
            }

            // Read Employee audit logs within this payroll month for job_title_id, basic_salary, iban changes
            $monthStart = $monthCarbon->copy()->startOfMonth()->startOfDay();
            $monthEnd   = $monthCarbon->copy()->endOfMonth()->endOfDay();
            $auditChangesByMonth[$month] = [];

            if (!empty($employeeIds)) {
                try {
                    $logs = ActivityLog::where('subject_type', Employee::class)
                        ->whereIn('subject_id', $employeeIds)
                        ->where('event', 'updated')
                        ->whereBetween('created_at', [$monthStart, $monthEnd])
                        ->orderBy('id', 'asc')
                        ->get();

                    foreach ($logs as $log) {
                        $props = $log->properties ? $log->properties->toArray() : [];
                        $attrs = $props['attributes'] ?? [];
                        $old   = $props['old'] ?? [];
                        $empId = (int) $log->subject_id;

                        foreach (['basic_salary', 'iban', 'job_title_id'] as $field) {
                            if (array_key_exists($field, $attrs)) {
                                $oldVal = $old[$field] ?? null;
                                $newVal = $attrs[$field] ?? null;
                                if ((string) $oldVal !== (string) $newVal) {
                                    $auditChangesByMonth[$month][$empId][$field] = [
                                        'old' => $oldVal,
                                        'new' => $newVal,
                                    ];
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // Gracefully skip audit log comparison if unavailable
                }
            }
        }

        foreach ($items as $item) {
            $flags = [];
            $fieldHighlights = [];
            $month = $item->payroll?->payroll_month;
            $emp = $item->employee;
            $empId = (int) $item->employee_id;

            if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
                $prev = $prevMonthItems[$month][$empId] ?? null;
                $audits = $auditChangesByMonth[$month][$empId] ?? [];

                // 1. NEW: hired in this payroll month, or absent from an existing previous month payroll
                $hireMonth = $emp?->hire_date ? Carbon::parse($emp->hire_date)->format('Y-m') : null;
                $isNewByHireDate = ($hireMonth === $month);
                $isNewByPayroll = (!empty($hasPrevMonthPayroll[$month]) && !$prev);
                if ($isNewByHireDate || $isNewByPayroll) {
                    $flags['new'] = [
                        'code'  => 'NEW',
                        'label' => __('New Joiner'),
                        'class' => 'bg-label-success',
                        'title' => $isNewByHireDate
                            ? __('Joined in :month', ['month' => $month]) . ' (' . $emp->hire_date->format('Y-m-d') . ')'
                            : __('Not in previous month payroll'),
                    ];
                }

                // 2. SAL: basic salary changed vs previous month payroll or via audit log
                $salOld = null;
                $salNew = (float) $item->basic_salary;
                $salChanged = false;
                if ($prev && round((float) $prev->basic_salary, 2) !== round($salNew, 2)) {
                    $salChanged = true;
                    $salOld = number_format((float) $prev->basic_salary, 2);
                } elseif (isset($audits['basic_salary'])) {
                    $salChanged = true;
                    $salOld = $audits['basic_salary']['old'] !== null ? number_format((float) $audits['basic_salary']['old'], 2) : '-';
                    $salNew = $audits['basic_salary']['new'] !== null ? (float) $audits['basic_salary']['new'] : $salNew;
                }
                if ($salChanged && empty($flags['new'])) {
                    $tip = __('Salary Changed') . ($salOld !== null ? ": {$salOld} → " . number_format($salNew, 2) : '');
                    $flags['salary'] = [
                        'code'  => 'SAL',
                        'label' => __('Salary Changed'),
                        'class' => 'bg-label-warning',
                        'title' => $tip,
                    ];
                    $fieldHighlights['basic_salary'] = $tip;
                }

                // 3. IBAN: IBAN changed vs previous month payroll or via audit log
                $curIban = trim((string) ($item->iban ?: ($emp?->iban ?? '')));
                $ibanChanged = false;
                $ibanOld = null;
                if ($prev) {
                    $prevIban = trim((string) ($prev->iban ?? ''));
                    if ($prevIban !== $curIban && ($prevIban !== '' || $curIban !== '')) {
                        $ibanChanged = true;
                        $ibanOld = $prevIban !== '' ? $prevIban : '-';
                    }
                } elseif (isset($audits['iban'])) {
                    $ibanChanged = true;
                    $ibanOld = !empty($audits['iban']['old']) ? (string) $audits['iban']['old'] : '-';
                }
                if ($ibanChanged && empty($flags['new'])) {
                    $tip = __('IBAN Changed') . ($ibanOld !== null ? ": {$ibanOld} → " . ($curIban ?: '-') : '');
                    $flags['iban'] = [
                        'code'  => 'IBAN',
                        'label' => __('IBAN Changed'),
                        'class' => 'bg-label-info',
                        'title' => $tip,
                    ];
                    $fieldHighlights['iban'] = $tip;
                }

                // 4. JOB: Job Title changed in this month (via audit log)
                if (isset($audits['job_title_id']) && empty($flags['new'])) {
                    $tip = __('Job Title Changed');
                    $flags['job_title'] = [
                        'code'  => 'JOB',
                        'label' => __('Job Title Changed'),
                        'class' => 'bg-label-primary',
                        'title' => $tip,
                    ];
                    $fieldHighlights['job_title'] = $tip;
                }
            }

            $item->setAttribute('change_flags', $flags);
            $item->setAttribute('change_highlights', $fieldHighlights);
            $item->setAttribute('change_codes', implode(', ', array_column($flags, 'code')));
        }
    }
}
