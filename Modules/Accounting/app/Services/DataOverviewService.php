<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Record counts and totals per data area (assets, purchases, fees, entries...),
 * the same overview the old-system workbook gives in its summary sheet.
 */
class DataOverviewService
{
    public function rows(): array
    {
        $rows = [];

        if ($this->has('accounting_fixed_assets')) {
            $q = $this->q('accounting_fixed_assets')->where('status', '!=', 'draft');
            $rows[] = $this->row('الأصول', (clone $q)->count(), (clone $q)->where('status', 'active')->count(),
                (clone $q)->sum('purchase_cost'),
                (clone $q)->sum(DB::raw('purchase_cost - accumulated_depreciation')), 'صافي القيمة الدفترية');
        }

        if ($this->has('accounting_fixed_asset_depreciations')) {
            $q = DB::table('accounting_fixed_asset_depreciations');
            $rows[] = $this->row('جدول الإهلاك', (clone $q)->count(), (clone $q)->where('status', 'posted')->count(),
                (clone $q)->sum('amount'), (clone $q)->where('status', '!=', 'posted')->sum('amount'), 'غير مرحّل');
        }

        if ($this->has('inventory_purchase_invoices')) {
            $q = $this->q('inventory_purchase_invoices')->where('status', 'posted');
            $rows[] = $this->row('فواتير المشتريات', (clone $q)->count(), (clone $q)->whereNotNull('journal_entry_id')->count(),
                (clone $q)->sum('total_amount'), (clone $q)->sum(DB::raw('total_amount - paid_amount')), 'غير مسدد');

            $items = DB::table('inventory_purchase_invoice_items as i')
                ->join('inventory_purchase_invoices as p', 'p.id', '=', 'i.purchase_invoice_id')
                ->where('p.status', 'posted');
            if (Schema::hasColumn('inventory_purchase_invoices', 'deleted_at')) {
                $items->whereNull('p.deleted_at');
            }
            $rows[] = $this->row('أصناف المشتريات', (clone $items)->count(), (clone $items)->whereNotNull('i.item_id')->count(),
                (clone $items)->sum('i.line_total'));
        }

        if ($this->has('fee_payments')) {
            $q = $this->q('fee_payments');
            $rows[] = $this->row('استمارات التسجيل', (clone $q)->whereNotNull('invoice_key')->distinct()->count('invoice_key'),
                (clone $q)->where('is_paid', 1)->whereNotNull('invoice_key')->distinct()->count('invoice_key'),
                (clone $q)->sum('amount'), (clone $q)->where('is_paid', 0)->sum('amount'), 'غير مسدد');
            $rows[] = $this->row('جدول الأقساط', (clone $q)->count(), (clone $q)->where('is_paid', 1)->count(),
                (clone $q)->sum('amount'), (clone $q)->where('is_paid', 0)->sum('amount'), 'غير مسدد');
            $rows[] = $this->row('المدفوعات', (clone $q)->where('is_paid', 1)->count(), null,
                (clone $q)->where('is_paid', 1)->sum('amount'));
        }

        if ($this->has('journal_entries')) {
            $q = $this->q('journal_entries');
            $rows[] = $this->row('القيود', (clone $q)->count(), (clone $q)->where('status', 'posted')->count(),
                (clone $q)->where('status', 'posted')->sum('total_debit'));
        }

        if ($this->has('inventory_suppliers')) {
            $q = $this->q('inventory_suppliers');
            $rows[] = $this->row('الموردين', (clone $q)->count(), (clone $q)->where('is_active', 1)->count());
        }

        if ($this->has('students')) {
            $q = $this->q('students');
            $rows[] = $this->row('الطلاب', (clone $q)->count(), null);
        }

        if ($this->has('model_has_roles')) {
            $rows[] = $this->row('أولياء الأمور', DB::table('model_has_roles')->where('role_id', 6)->distinct()->count('model_id'), null);
        }

        if ($this->has('student_withdrawal_requests')) {
            $rows[] = $this->row('طلبات الانسحاب', $this->q('student_withdrawal_requests')->count(), null);
        }

        return $rows;
    }

    private function row(string $label, int $count, ?int $approved, $total = null, $remaining = null, ?string $remainingNote = null): array
    {
        return [
            'label' => $label,
            'count' => $count,
            'approved' => $approved,
            'total' => $total === null ? null : (float) $total,
            'remaining' => $remaining === null ? null : (float) $remaining,
            'remaining_note' => $remainingNote,
        ];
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
