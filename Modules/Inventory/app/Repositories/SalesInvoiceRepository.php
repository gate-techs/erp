<?php

namespace Modules\Inventory\Repositories;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Support\LedgerParty;
use Modules\Inventory\Models\SalesInvoice;
use Modules\Inventory\Models\SalesInvoiceItem;
use Modules\Inventory\Models\SalesReceipt;
use Modules\Inventory\Models\StockMovement;
use Modules\Inventory\Repositories\Contracts\SalesInvoiceRepositoryInterface;

class SalesInvoiceRepository implements SalesInvoiceRepositoryInterface
{
    private const PAID = '(SELECT COALESCE(SUM(receipt.amount), 0) FROM inventory_sales_receipts receipt WHERE receipt.sales_invoice_id = inventory_sales_invoices.id)';

    /** Differences below this are rounding. */
    private const ROUNDING = 0.0005;

    /** Number of the sales entries of the old books. They were imported as manual entries. */
    private const OLD_BOOKS = 'ACC-SINV-%';

    //------------------------------------------
    public function transaction(Closure $work): mixed
    {
        return DB::transaction($work);
    }

    //------------------------------------------
    public function page(array $filters, int $page): LengthAwarePaginator
    {
        return $this->withPaid($this->filtered($filters))
            ->with(['costCenter', 'lines.item.translations', 'lines.incomeAccount.translations'])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'], ['*'], 'page', $page);
    }

    //------------------------------------------
    public function totals(array $filters): array
    {
        $posted = "status = '" . SalesInvoice::STATUS_POSTED . "'";
        $draft = "status = '" . SalesInvoice::STATUS_DRAFT . "'";
        $row = DB::query()
            ->fromSub($this->withPaid($this->filtered($filters))->toBase(), 'invoice')
            ->selectRaw("SUM($posted) as count")
            ->selectRaw("SUM(CASE WHEN $posted THEN total_amount ELSE 0 END) as sales")
            ->selectRaw("SUM(CASE WHEN $posted THEN paid_amount ELSE 0 END) as paid")
            // What was returned to the customer is not a debt on them
            ->selectRaw("SUM(CASE WHEN $posted THEN GREATEST(total_amount - paid_amount, 0) ELSE 0 END) as still_left")
            ->selectRaw("SUM($draft) as drafts")
            ->selectRaw("SUM(CASE WHEN $draft THEN total_amount ELSE 0 END) as drafts_amount")
            ->first();

        return [
            'count' => (int) $row->count,
            'sales' => (float) $row->sales,
            'paid' => (float) $row->paid,
            'left' => (float) $row->still_left,
            'drafts' => (int) $row->drafts,
            'drafts_amount' => (float) $row->drafts_amount,
        ];
    }

    //------------------------------------------
    public function incomeAccounts(?int $entityId): Collection
    {
        return Account::with('translations')
            ->whereIn('id', SalesInvoiceItem::query()->select('income_account_id')->whereNotNull('income_account_id')->distinct())
            ->when($entityId, fn ($query) => $query->where('entity_id', $entityId))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Account $account) => [$account->id => "{$account->code} - {$account->name}"]);
    }

    //------------------------------------------
    public function find(int $id): SalesInvoice
    {
        return $this->withPaid(SalesInvoice::query())
            ->with([
                'entity.translations', 'warehouse.translations', 'costCenter', 'creator', 'poster', 'journalEntry',
                'lines.item.translations', 'lines.item.unit.translations', 'lines.incomeAccount.translations', 'receipts.journalEntry',
            ])
            ->findOrFail($id);
    }

    //------------------------------------------
    public function lock(int $id): SalesInvoice
    {
        return SalesInvoice::query()->lockForUpdate()->findOrFail($id);
    }

    //------------------------------------------
    public function lockByNumber(int $entityId, string $number): ?SalesInvoice
    {
        return $this->numbered($entityId, $number)->lockForUpdate()->first();
    }

    //------------------------------------------
    public function byNumber(int $entityId, string $number): ?SalesInvoice
    {
        return $this->numbered($entityId, $number)->first();
    }

    //------------------------------------------
    public function ofEntry(int $entryId): ?SalesInvoice
    {
        return SalesInvoice::query()->where('journal_entry_id', $entryId)->lockForUpdate()->first();
    }

    //------------------------------------------
    public function create(array $data): SalesInvoice
    {
        return SalesInvoice::create($data);
    }

    //------------------------------------------
    public function update(SalesInvoice $invoice, array $data): SalesInvoice
    {
        $invoice->update($data);

        return $invoice;
    }

    //------------------------------------------
    public function replaceLines(SalesInvoice $invoice, array $lines): void
    {
        $invoice->lines()->delete();
        $invoice->lines()->createMany($lines);
    }

    //------------------------------------------
    public function saveCosts(SalesInvoice $invoice, array $costs): void
    {
        foreach ($costs as $lineId => $cost) {
            $invoice->lines()->whereKey($lineId)->update(['cost_amount' => $cost]);
        }
    }

    //------------------------------------------
    public function delete(SalesInvoice $invoice): void
    {
        $invoice->delete();
    }

    //------------------------------------------
    public function nextNumber(int $entityId, string $prefix): string
    {
        $last = SalesInvoice::withoutGlobalScopes()
            ->where('entity_id', $entityId)
            ->where('invoice_number', 'like', "{$prefix}%")
            ->orderByRaw('LENGTH(invoice_number) DESC')
            ->orderByDesc('invoice_number')
            ->lockForUpdate()
            ->value('invoice_number');

        return $prefix . str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }

    //------------------------------------------
    public function openOf(SalesInvoice $invoice): Collection
    {
        return $this->open($invoice->entity_id)
            ->where('customer_name', $invoice->customer_name)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();
    }

    //------------------------------------------
    public function searchOpen(int $entityId, string $search, int $limit): Collection
    {
        $like = '%' . addcslashes($search, '\\%_') . '%';

        return $this->open($entityId)
            ->where(fn ($any) => $any->where('invoice_number', 'like', $like)->orWhere('customer_name', 'like', $like))
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    //------------------------------------------
    public function paid(int $invoiceId): float
    {
        return round((float) SalesReceipt::where('sales_invoice_id', $invoiceId)->sum('amount'), 3);
    }

    //------------------------------------------
    public function addReceipt(int $invoiceId, int $entryId, float $amount): void
    {
        SalesReceipt::updateOrCreate(['sales_invoice_id' => $invoiceId, 'journal_entry_id' => $entryId], ['amount' => $amount]);
    }

    //------------------------------------------
    public function deleteReceiptsOfEntry(int $entryId): void
    {
        SalesReceipt::where('journal_entry_id', $entryId)->delete();
    }

    //------------------------------------------
    public function receivableAccountId(SalesInvoice $invoice): ?int
    {
        return DB::table('journal_entry_lines')
            ->where('journal_entry_id', $invoice->journal_entry_id)
            ->where(fn ($any) => $any->where('partner_type', LedgerParty::PARTNER_TYPES[LedgerParty::CUSTOMER])
                ->orWhere(fn ($old) => $old->whereNull('partner_type')->whereNotNull('partner_name')))
            ->value('account_id');
    }

    //------------------------------------------
    public function lastPrices(int $entityId): array
    {
        return SalesInvoiceItem::query()
            ->join('inventory_sales_invoices as invoice', 'invoice.id', '=', 'inventory_sales_invoice_items.sales_invoice_id')
            ->where('invoice.entity_id', $entityId)
            ->whereNotNull('inventory_sales_invoice_items.item_id')
            ->orderBy('inventory_sales_invoice_items.id')
            ->pluck('inventory_sales_invoice_items.unit_price', 'inventory_sales_invoice_items.item_id')
            ->map(fn ($price) => (float) $price)
            ->all();
    }

    //------------------------------------------
    public function categoryAccounts(int $entityId, ?array $itemIds = null): array
    {
        $rows = DB::table('items')
            ->join('inventory_category_accounts as category', 'category.item_category_id', '=', 'items.category_id')
            ->where('category.entity_id', $entityId)
            ->when($itemIds !== null, fn ($query) => $query->whereIn('items.id', $itemIds))
            ->get(['items.id', 'category.income_account_id', 'category.cost_account_id']);

        return [
            'income' => $rows->pluck('income_account_id', 'id')->filter()->all(),
            'cost' => $rows->pluck('cost_account_id', 'id')->filter()->all(),
        ];
    }

    //------------------------------------------
    public function movements(SalesInvoice $invoice): Collection
    {
        return StockMovement::query()->whereIn('sales_invoice_item_id', $invoice->lines()->select('id'))->orderBy('id')->get();
    }

    //------------------------------------------
    public function oldEntries(int $afterId, int $limit): Collection
    {
        return JournalEntry::withoutGlobalScopes()
            ->with('lines.account')
            ->withExists(['reversalEntry as is_reversed'])
            ->whereNull('deleted_at')
            ->where('id', '>', $afterId)
            ->where('is_reversal', false)
            ->where('status', JournalEntryStatus::POSTED->value)
            ->where('entry_number', 'like', self::OLD_BOOKS)
            ->whereHas('lines', fn ($line) => $line->whereNotNull('partner_name'))
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    //------------------------------------------
    public function customerReceiptLines(): Collection
    {
        $customers = DB::table('inventory_sales_invoices as invoice')
            ->join('journal_entry_lines as line', 'line.journal_entry_id', '=', 'invoice.journal_entry_id')
            ->where('invoice.invoice_number', 'like', self::OLD_BOOKS)
            ->whereColumn('line.partner_name', 'invoice.customer_name')
            ->distinct()
            ->select(['line.account_id', 'line.partner_name']);

        return DB::table('journal_entry_lines as line')
            ->joinSub($customers, 'customer', fn ($join) => $join
                ->on('customer.account_id', '=', 'line.account_id')
                ->on('customer.partner_name', '=', 'line.partner_name'))
            ->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->whereNull('entry.deleted_at')
            ->where('entry.is_reversal', false)
            ->where('entry.status', JournalEntryStatus::POSTED->value)
            ->where('entry.entry_number', 'not like', self::OLD_BOOKS)
            ->where('line.credit', '>', 0)
            ->whereNotExists(fn ($reversal) => $reversal->from('journal_entries as reversal')
                ->whereColumn('reversal.reversed_entry_id', 'entry.id')
                ->whereNull('reversal.deleted_at'))
            ->orderBy('line.id')
            ->get(['entry.id', 'entry.entity_id', 'entry.narration', 'line.description', 'line.credit', 'line.partner_name as customer_name']);
    }

    //------------------------------------------
    public function oldInvoicesOf(int $entityId, string $customerName): array
    {
        return SalesInvoice::query()
            ->where('entity_id', $entityId)
            ->where('customer_name', $customerName)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->where('invoice_number', 'like', self::OLD_BOOKS)
            ->pluck('total_amount', 'invoice_number')
            ->map(fn ($total) => (float) $total)
            ->all();
    }

    //------------------------------------------
    public function idsByNumber(): Collection
    {
        return SalesInvoice::withoutGlobalScopes()
            ->toBase()
            ->get(['id', 'entity_id', 'invoice_number'])
            ->mapWithKeys(fn (object $invoice) => ["{$invoice->entity_id}|{$invoice->invoice_number}" => $invoice->id]);
    }

    //------------------------------------------
    private function numbered(int $entityId, string $number): Builder
    {
        return SalesInvoice::query()->where('entity_id', $entityId)->where('invoice_number', $number);
    }

    //------------------------------------------
    private function open(int $entityId): Builder
    {
        return $this->withPaid(SalesInvoice::query())
            ->where('entity_id', $entityId)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->whereRaw('total_amount - ' . self::PAID . ' > ' . self::ROUNDING);
    }

    //------------------------------------------
    private function withPaid(Builder $query): Builder
    {
        return $query->select('inventory_sales_invoices.*')->selectRaw(self::PAID . ' as paid_amount');
    }

    //------------------------------------------
    private function filtered(array $filters): Builder
    {
        $like = '%' . addcslashes($filters['search'], '\\%_') . '%';
        $isPosted = fn (Builder $query) => $query->where('status', SalesInvoice::STATUS_POSTED);

        return SalesInvoice::query()
            ->when($filters['entity_id'], fn ($query, $id) => $query->where('entity_id', $id))
            ->when($filters['from_date'], fn ($query, $date) => $query->where('invoice_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, $date) => $query->where('invoice_date', '<=', $date))
            ->when($filters['cost_center_id'], fn ($query, $id) => $query->where('cost_center_id', $id))
            ->when($filters['income_account_id'], fn ($query, $id) => $query->whereHas('lines', fn ($line) => $line->where('income_account_id', $id)))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['payment'] === 'paid', fn ($query) => $isPosted($query)->whereRaw('total_amount - ' . self::PAID . ' <= ' . self::ROUNDING))
            ->when($filters['payment'] === 'partial', fn ($query) => $isPosted($query)
                ->whereRaw(self::PAID . ' > 0')
                ->whereRaw('total_amount - ' . self::PAID . ' > ' . self::ROUNDING))
            ->when($filters['payment'] === 'unpaid', fn ($query) => $isPosted($query)->where('total_amount', '>', 0)->whereRaw(self::PAID . ' = 0'))
            ->when($filters['search'] !== '', fn ($query) => $query->where(fn ($any) => $any
                ->where('invoice_number', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhereHas('lines', fn ($line) => $line->where('description', 'like', $like)
                    ->orWhereHas('item', fn ($item) => $item->where('code', 'like', $like)
                        ->orWhereHas('translations', fn ($name) => $name->where('name', 'like', $like))))));
    }
}
