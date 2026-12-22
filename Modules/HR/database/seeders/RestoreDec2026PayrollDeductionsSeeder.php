<?php

namespace Modules\HR\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\HR\Enums\PayrollStatus;
use Modules\HR\Models\Employee;
use Modules\HR\Models\Payroll;
use Modules\HR\Models\PayrollItem;

class RestoreDec2026PayrollDeductionsSeeder extends Seeder
{
    /**
     * Exact December 2026 payroll deductions (26-day basis) restored from approved sheets.
     *
     * @var array<string, array{days: float, deduction: float}>
     */
    protected array $adjustments = [
        'EMP030'   => ['days' => 23, 'deduction' => 159.23], // Gavinikada Sunitha (180 -> 20.77)
        'EMP033'   => ['days' => 6,  'deduction' => 96.92],  // Ruth Chinyere Chukwumeze (420 -> 323.08)
        'EMP042'   => ['days' => 3,  'deduction' => 57.69],  // Rana Mohamed Abdelaziz Ghazal (500 -> 442.31)
        'EMP-0121' => ['days' => 25, 'deduction' => 288.46], // Tarteel Mohamed Ahmed adem (300 -> 11.54)
        'EMP-0125' => ['days' => 9,  'deduction' => 259.62], // Dina Diaa Almnla (750 -> 490.38)
        'EMP-0126' => ['days' => 9,  'deduction' => 69.23],  // Tsion Demelash (200 -> 130.77)
        'EMP-0127' => ['days' => 4,  'deduction' => 24.62],  // Nageswari Maditthapu Peruri (160 -> 135.38)
        'EMP-0128' => ['days' => 4,  'deduction' => 53.85],  // Lujain Mohammad Mahmoud Abu Mousa (350 -> 296.15)
        'EMP-0131' => ['days' => 8,  'deduction' => 49.23],  // Naga Setti Devi Lakshmi (160 -> 110.77)
    ];

    public function run(): void
    {
        $payroll = Payroll::where('payroll_month', '2026-12')
            ->where('status', PayrollStatus::DRAFT->value)
            ->orderByDesc('id')
            ->first();

        if (! $payroll) {
            if ($this->command) {
                $this->command->error('No active draft payroll found for 2026-12.');
            }
            return;
        }

        $updated = 0;

        foreach ($this->adjustments as $code => $adj) {
            $employee = Employee::where('employee_code', $code)->first();
            if (! $employee) {
                if ($this->command) {
                    $this->command->warn("Employee {$code} not found — skipped.");
                }
                continue;
            }

            $item = PayrollItem::where('payroll_id', $payroll->id)
                ->where('employee_id', $employee->id)
                ->first();

            if (! $item) {
                if ($this->command) {
                    $this->command->warn("Payroll item for {$code} not found in payroll #{$payroll->id} — skipped.");
                }
                continue;
            }

            $absenceDeduction = round((float) $adj['deduction'], 2);
            $totalDeductions = round(
                $absenceDeduction
                + (float) $item->late_deduction
                + (float) $item->loans_deduction
                + (float) $item->penalties_deduction
                + (float) $item->insurance_deduction
                + (float) $item->other_deductions,
                2
            );
            $netSalary = max(0.00, round((float) $item->gross_salary - $totalDeductions, 2));

            $item->update([
                'absence_days'      => $adj['days'],
                'absence_deduction' => $absenceDeduction,
                'total_deductions'  => $totalDeductions,
                'net_salary'        => $netSalary,
            ]);

            if ($this->command) {
                $this->command->info(sprintf(
                    '%s | days=%s | absence_ded=%.2f | total_ded=%.2f | net=%.2f',
                    $code,
                    $adj['days'],
                    $absenceDeduction,
                    $totalDeductions,
                    $netSalary
                ));
            }

            $updated++;
        }

        $totals = PayrollItem::where('payroll_id', $payroll->id)
            ->selectRaw('
                COALESCE(SUM(basic_salary), 0) AS total_basic_salary,
                COALESCE(SUM(allowances_amount), 0) AS total_allowances,
                COALESCE(SUM(overtime_amount), 0) AS total_overtime,
                COALESCE(SUM(rewards_amount), 0) AS total_rewards,
                COALESCE(SUM(gross_salary), 0) AS total_gross,
                COALESCE(SUM(loans_deduction), 0) AS total_loans_deduction,
                COALESCE(SUM(penalties_deduction), 0) AS total_penalties_deduction,
                COALESCE(SUM(absence_deduction), 0) AS total_absence_deduction,
                COALESCE(SUM(total_deductions), 0) AS total_deductions,
                COALESCE(SUM(net_salary), 0) AS total_net,
                COUNT(*) AS employees_count
            ')
            ->first();

        $payroll->update([
            'total_basic_salary'        => $totals->total_basic_salary,
            'total_allowances'          => $totals->total_allowances,
            'total_overtime'            => $totals->total_overtime,
            'total_rewards'             => $totals->total_rewards,
            'total_gross'               => $totals->total_gross,
            'total_loans_deduction'     => $totals->total_loans_deduction,
            'total_penalties_deduction' => $totals->total_penalties_deduction,
            'total_absence_deduction'   => $totals->total_absence_deduction,
            'total_deductions'          => $totals->total_deductions,
            'total_net'                 => $totals->total_net,
            'employees_count'           => $totals->employees_count,
        ]);

        if ($this->command) {
            $fresh = $payroll->fresh();
            $this->command->info(sprintf(
                'Updated %d item(s) in payroll #%d (%s). Totals => absence_ded=%.2f | total_ded=%.2f | net=%.2f',
                $updated,
                $fresh->id,
                $fresh->payroll_number,
                $fresh->total_absence_deduction,
                $fresh->total_deductions,
                $fresh->total_net
            ));
        }
    }
}
