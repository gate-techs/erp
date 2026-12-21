<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The old-system workbook summary ("الرئيسية" sheet, export of 2026-12-17)
 * next to what the system holds now, per data area.
 */
class DataOverviewService
{
    public const SHEET_DATE = '2026-12-17';

    /** label => [rows, approved, total (approved), remaining] as printed in the workbook. */
    private const SHEET = [
        'الأصول' => [299, 266, 414714.741, null],
        'جدول الإهلاك' => [15007, 15007, 413055.545, null],
        'فواتير المشتريات' => [91, 73, 435368.315, 412025.965],
        'أصناف المشتريات' => [663, 488, 435368.315, null],
        'استمارات التسجيل' => [550, 548, 832684.125, 241180.476],
        'مكوّنات الرسوم' => [999, 995, 832684.125, null],
        'جدول الأقساط' => [3164, 3157, 726737.909, null],
        'المدفوعات' => [1967, 1782, 453444.889, null],
        'مراجع المدفوعات' => [1967, 1782, 454143.399, null],
        'قيود الذمم' => [3261, 3261, 1170992.821, null],
        'حسابات الذمم' => [23, 23, null, null],
        'الموردين' => [275, 275, null, null],
        'العملاء' => [436, 436, null, null],
        'الطلاب' => [430, 430, null, null],
        'قيود اليومية (GL)' => [null, null, 3708913.677, null],
    ];

    public function rows(): array
    {
        $system = $this->system();
        $rows = [];
        foreach (self::SHEET as $label => [$count, $approved, $total, $remaining]) {
            $sys = $system[$label] ?? [null, null, null];
            $rows[] = [
                'label' => $label,
                'sheet_count' => $count,
                'sheet_approved' => $approved,
                'sheet_total' => $total,
                'sheet_remaining' => $remaining,
                'sys_count' => $sys[0],
                'sys_total' => $sys[1],
                'sys_remaining' => $sys[2],
                'diff' => ($total !== null && $sys[1] !== null) ? round($sys[1] - $total, 3) : null,
            ];
        }

        return $rows;
    }

    /** label => [rows, total, remaining] from the database. */
    private function system(): array
    {
        $s = [];

        if ($this->has('accounting_fixed_assets')) {
            $q = $this->q('accounting_fixed_assets');
            $s['الأصول'] = [(clone $q)->count(), (float) (clone $q)->sum('purchase_cost'), null];
        }
        if ($this->has('accounting_fixed_asset_depreciations')) {
            $q = DB::table('accounting_fixed_asset_depreciations');
            $s['جدول الإهلاك'] = [(clone $q)->count(), (float) (clone $q)->sum('amount'), null];
        }
        if ($this->has('inventory_purchase_invoices')) {
            $q = $this->q('inventory_purchase_invoices');
            $s['فواتير المشتريات'] = [(clone $q)->count(), (float) (clone $q)->sum('total_amount'),
                (float) (clone $q)->sum(DB::raw('total_amount - paid_amount'))];
            $items = DB::table('inventory_purchase_invoice_items as i')
                ->join('inventory_purchase_invoices as p', 'p.id', '=', 'i.purchase_invoice_id');
            if (Schema::hasColumn('inventory_purchase_invoices', 'deleted_at')) {
                $items->whereNull('p.deleted_at');
            }
            $s['أصناف المشتريات'] = [(clone $items)->count(), (float) (clone $items)->sum('i.line_total'), null];
        }
        if ($this->has('fee_payments')) {
            $q = $this->q('fee_payments');
            $all = (float) (clone $q)->sum('amount');
            $unpaid = (float) (clone $q)->where('is_paid', 0)->sum('amount');
            $paid = (clone $q)->where('is_paid', 1);
            $s['استمارات التسجيل'] = [(clone $q)->whereNotNull('invoice_key')->distinct()->count('invoice_key'), $all, $unpaid];
            $s['جدول الأقساط'] = [(clone $q)->count(), $all, null];
            $s['المدفوعات'] = [(clone $paid)->count(), (float) (clone $paid)->sum('amount'), null];
        }
        if ($this->has('student_semester_fees')) {
            $s['مكوّنات الرسوم'] = [$this->q('student_semester_fees')->count(), null, null];
        }
        if ($this->has('inventory_suppliers')) {
            $s['الموردين'] = [$this->q('inventory_suppliers')->count(), null, null];
        }
        if ($this->has('students')) {
            $s['الطلاب'] = [$this->q('students')->count(), null, null];
        }
        if ($this->has('students') && Schema::hasColumn('students', 'parent_id')) {
            $s['العملاء'] = [$this->q('students')->whereNotNull('parent_id')->distinct()->count('parent_id'), null, null];
        }
        if ($this->has('journal_entries')) {
            $q = $this->q('journal_entries')->where('status', 'posted');
            $s['قيود اليومية (GL)'] = [(clone $q)->count(), (float) (clone $q)->sum('total_debit'), null];
        }

        return $s;
    }

    private function has(string $table): bool
    {
        return Schema::hasTable($table);
    }

    private function q(string $table)
    {
        $q = DB::table($table);
        if (Schema::hasColumn($table, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return $q;
    }
}
